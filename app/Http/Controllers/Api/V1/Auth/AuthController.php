<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Enums\AccountStatus;
use App\Enums\AccountType;
use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\CandidateProfile;
use App\Models\Role;
use App\Models\User;
use App\Notifications\AccountRegistered;
use App\Notifications\PasswordChanged;
use App\Services\AccountDataExporter;
use App\Services\AuditLogger;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    private const MAX_FAILED_ATTEMPTS = 5;

    private const LOCK_MINUTES = 15;

    public function register(RegisterRequest $request): JsonResponse
    {
        $data = $request->validated();

        $user = DB::transaction(function () use ($data) {
            $user = User::create([
                'name' => trim($data['first_name'].' '.$data['last_name']),
                'email' => strtolower($data['email']),
                'phone' => $data['phone'] ?? null,
                'password' => $data['password'],
                'account_type' => $data['account_type'],
                'terms_accepted_at' => now(),
                'terms_version' => config('zaoki.legal.terms_version'),
                'privacy_accepted_at' => now(),
                'privacy_version' => config('zaoki.legal.privacy_version'),
            ]);

            if ($data['account_type'] === AccountType::Candidate->value) {
                $user->assignRole(Role::CANDIDATE);
                $profile = new CandidateProfile([
                    'first_name' => $data['first_name'],
                    'last_name' => $data['last_name'],
                    'phone' => $data['phone'] ?? null,
                ]);
                $user->candidateProfile()->save($profile);
            } else {
                $user->assignRole(Role::RECRUITER);
            }

            return $user;
        });

        event(new Registered($user));
        $user->notify(new AccountRegistered($data['account_type'] === AccountType::Recruiter->value));

        return response()->json([
            'message' => 'Compte créé. Un e-mail de vérification vous a été envoyé.',
            'token' => $user->createToken($data['device_name'] ?? 'web')->plainTextToken,
            'user' => new UserResource($user->load('roles')),
        ], 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::where('email', strtolower($request->email))->first();

        // Le mot de passe est toujours vérifié (hachage factice si le compte n'existe pas) :
        // même temps de réponse et même message, qu'un compte existe, soit verrouillé ou non.
        $passwordOk = Hash::check($request->password, $user?->password ?? self::dummyHash());

        if (! $user || $user->isLocked() || ! $passwordOk) {
            if ($user && ! $user->isLocked()) {
                $this->registerFailedAttempt($user);
            }

            throw ValidationException::withMessages(['email' => self::FAILED_LOGIN_MESSAGE]);
        }

        if ($user->status === AccountStatus::Suspended) {
            throw ValidationException::withMessages(['email' => 'Votre compte est suspendu. Contactez le support.']);
        }

        $user->forceFill([
            'failed_login_attempts' => 0,
            'status' => AccountStatus::Active,
            'locked_until' => null,
            'last_login_at' => now(),
        ])->save();

        return response()->json([
            'token' => $user->createToken($request->device_name ?? 'web')->plainTextToken,
            'user' => new UserResource($user->load('roles')),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => 'Déconnexion effectuée.']);
    }

    /** Compte de l'utilisateur et ses capacités. */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load('roles', 'candidateProfile');

        return response()->json([
            'data' => [
                ...(new UserResource($user))->resolve($request),
                'permissions' => $user->hasRole(Role::ADMIN) ? ['*'] : $user->permissionNames(),
                'capabilities' => [
                    'is_candidate' => $user->candidateProfile !== null,
                    'is_recruiter' => $user->hasRole(Role::RECRUITER),
                    'is_moderator' => $user->hasRole(Role::MODERATOR),
                    'is_admin' => $user->hasRole(Role::ADMIN),
                ],
                'candidate_profile_id' => $user->candidateProfile?->id,
                'companies' => $user->activeCompanies()->get(['companies.id', 'public_name', 'slug', 'verification_status'])
                    ->map(fn ($c) => [
                        'id' => $c->id,
                        'public_name' => $c->public_name,
                        'slug' => $c->slug,
                        'verification_status' => $c->verification_status->value,
                        'role' => $c->pivot->role->value,
                    ]),
                'notification_preferences' => $user->notification_preferences ?? (object) [],
                'unread_notifications' => $user->unreadNotifications()->count(),
            ],
        ]);
    }

    public function updatePreferences(Request $request): JsonResponse
    {
        $data = $request->validate([
            'notification_preferences' => ['required', 'array'],
            'notification_preferences.*' => ['array'],
            'notification_preferences.*.mail' => ['boolean'],
            'timezone' => ['sometimes', 'timezone'],
        ]);

        $request->user()->update($data);

        return response()->json(['message' => 'Préférences enregistrées.']);
    }

    /** Modification des informations du compte (§ 3.5). Changer d'e-mail exige le mot de passe et une nouvelle vérification. */
    public function update(Request $request): JsonResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'min:2', 'max:200'],
            'phone' => ['sometimes', 'nullable', 'string', 'regex:/^\+?[0-9 ]{8,20}$/', Rule::unique('users', 'phone')->ignore($user->id)],
            'email' => ['sometimes', 'string', 'email:rfc', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'current_password' => ['required_with:email', 'current_password'],
        ]);

        $old = $user->only('name', 'email', 'phone');
        $emailChanged = isset($data['email']) && strtolower($data['email']) !== $user->email;

        $user->fill(collect($data)->only(['name', 'phone'])->all());

        if ($emailChanged) {
            $user->email = strtolower($data['email']);
            $user->email_verified_at = null;
        }

        $user->save();

        if ($emailChanged) {
            $user->sendEmailVerificationNotification();
        }

        AuditLogger::log('user.account_updated', $user, $old, $user->only('name', 'email', 'phone'));

        return response()->json([
            'message' => $emailChanged ? 'Compte mis à jour. Confirmez votre nouvelle adresse e-mail.' : 'Compte mis à jour.',
            'user' => new UserResource($user->load('roles')),
        ]);
    }

    /** Changement de mot de passe : les autres sessions sont fermées, l'utilisateur est prévenu. */
    public function updatePassword(Request $request): JsonResponse
    {
        $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', 'different:current_password', Password::min(8)->letters()->numbers()],
        ]);

        $user = $request->user();
        $user->password = $request->password;
        $user->save();

        $current = $user->currentAccessToken();
        $user->tokens()->when($current?->id, fn ($q, $id) => $q->whereKeyNot($id))->delete();

        AuditLogger::log('user.password_changed', $user);
        $user->notify(new PasswordChanged);

        return response()->json(['message' => 'Mot de passe modifié. Vos autres sessions ont été fermées.']);
    }

    /** Déconnexion de tous les appareils (jeton perdu, appareil volé…). */
    public function logoutAll(Request $request): JsonResponse
    {
        $request->user()->tokens()->delete();
        AuditLogger::log('user.logged_out_everywhere', $request->user());

        return response()->json(['message' => 'Toutes vos sessions ont été fermées.']);
    }

    /** Export des données personnelles (droit d'accès et de portabilité). Les fichiers sont listés, pas joints. */
    public function export(Request $request, AccountDataExporter $exporter): JsonResponse
    {
        AuditLogger::log('user.data_exported', $request->user());

        return response()->json(['data' => $exporter->export($request->user())])
            ->header('Content-Disposition', 'attachment; filename="zaoki-mes-donnees.json"');
    }

    /**
     * Suppression du compte par l'utilisateur : suppression logique et déconnexion immédiate,
     * puis anonymisation automatique après la durée de conservation (config zaoki.privacy).
     */
    public function destroy(Request $request): JsonResponse
    {
        $request->validate(['password' => ['required', 'current_password']]);

        $user = $request->user();
        AuditLogger::log('user.account_deleted', $user, [], [], 'Suppression demandée par l’utilisateur');
        $user->tokens()->delete();
        $user->delete();

        return response()->json([
            'message' => 'Compte supprimé. Vos données personnelles seront anonymisées à l’issue de la durée légale de conservation.',
        ]);
    }

    public const FAILED_LOGIN_MESSAGE = 'Identifiants incorrects, ou compte temporairement verrouillé après plusieurs échecs. Réessayez dans quelques minutes.';

    private static function dummyHash(): string
    {
        static $hash = null;

        return $hash ??= Hash::make('zaoki-dummy-password');
    }

    private function registerFailedAttempt(?User $user): void
    {
        if (! $user) {
            return;
        }

        $user->increment('failed_login_attempts');

        if ($user->failed_login_attempts >= self::MAX_FAILED_ATTEMPTS) {
            $user->forceFill([
                'status' => AccountStatus::Locked,
                'locked_until' => now()->addMinutes(self::LOCK_MINUTES),
                'failed_login_attempts' => 0,
            ])->save();
        }
    }
}
