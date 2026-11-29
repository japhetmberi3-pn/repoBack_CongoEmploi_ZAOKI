<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\AccountStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', 'string', 'exists:roles,name'],
            'status' => ['nullable', Rule::enum(AccountStatus::class)],
            'with_trashed' => ['nullable', 'boolean'],
        ]);

        $users = User::query()
            ->when($request->boolean('with_trashed'), fn ($q) => $q->withTrashed())
            ->when($request->q ? '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $request->q).'%' : null, fn ($q, $t) => $q->where(fn ($w) => $w->where('name', 'like', $t)->orWhere('email', 'like', $t)))
            ->when($request->role, fn ($q, $r) => $q->whereHas('roles', fn ($w) => $w->where('name', $r)))
            ->when($request->status, fn ($q, $s) => $q->where('status', $s))
            ->with('roles')
            ->latest()
            ->paginate(30);

        return UserResource::collection($users);
    }

    public function show(User $user): JsonResponse
    {
        $user->load(['roles', 'candidateProfile', 'companies']);

        return response()->json([
            'data' => new UserResource($user),
            'companies' => $user->companies->map(fn ($c) => ['id' => $c->id, 'public_name' => $c->public_name, 'role' => $c->pivot->role]),
            'last_login_at' => $user->last_login_at,
            'terms' => ['accepted_at' => $user->terms_accepted_at, 'version' => $user->terms_version],
            'privacy' => ['accepted_at' => $user->privacy_accepted_at, 'version' => $user->privacy_version],
        ]);
    }

    /** Activation / suspension — motif obligatoire. */
    public function updateStatus(Request $request, User $user): UserResource
    {
        $data = $request->validate([
            'status' => ['required', Rule::in([AccountStatus::Active->value, AccountStatus::Suspended->value])],
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        $this->preventSelfAction($request, $user);

        $old = $user->status;
        $user->forceFill([
            'status' => $data['status'],
            'status_reason' => $data['reason'],
            'locked_until' => null,
            'failed_login_attempts' => 0,
        ])->save();

        if ($data['status'] === AccountStatus::Suspended->value) {
            $user->tokens()->delete();
        }

        AuditLogger::log('user.status_changed', $user, ['status' => $old->value], ['status' => $data['status']], $data['reason']);

        return new UserResource($user->load('roles'));
    }

    /** Changement de rôles — permission spécifique et motif obligatoire. */
    public function updateRoles(Request $request, User $user): UserResource
    {
        $data = $request->validate([
            'roles' => ['present', 'array'],
            'roles.*' => ['string', 'exists:roles,name'],
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        $this->preventSelfAction($request, $user);

        if (in_array(Role::ADMIN, $data['roles'], true) && ! $request->user()->hasRole(Role::ADMIN)) {
            abort(403, 'Seul un administrateur peut attribuer le rôle administrateur.');
        }

        $old = $user->roles->pluck('name')->all();
        $ids = Role::whereIn('name', $data['roles'])->pluck('id');
        $user->roles()->sync($ids->mapWithKeys(fn ($id) => [$id => ['assigned_by' => $request->user()->id, 'created_at' => now()]]));

        AuditLogger::log('user.roles_changed', $user, ['roles' => $old], ['roles' => $data['roles']], $data['reason']);

        return new UserResource($user->load('roles'));
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:1000']]);
        $this->preventSelfAction($request, $user);

        $user->tokens()->delete();
        $user->delete();

        AuditLogger::log('user.deleted', $user, [], [], $data['reason']);

        return response()->json(null, 204);
    }

    private function preventSelfAction(Request $request, User $user): void
    {
        if ($request->user()->is($user)) {
            throw ValidationException::withMessages(['user' => 'Vous ne pouvez pas effectuer cette action sur votre propre compte.']);
        }
    }
}
