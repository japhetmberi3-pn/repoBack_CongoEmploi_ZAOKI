<?php

namespace App\Http\Controllers\Api\V1\Recruiter;

use App\Enums\CompanyMemberRole;
use App\Enums\CompanyMemberStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCompanyRequest;
use App\Http\Resources\CompanyResource;
use App\Models\Company;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\CompanyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CompanyController extends Controller
{
    public function __construct(private CompanyService $service) {}

    /** Entreprises auxquelles le recruteur est rattaché. */
    public function index(Request $request): AnonymousResourceCollection
    {
        return CompanyResource::collection($request->user()->activeCompanies()->with(['city', 'sector'])->get());
    }

    public function store(StoreCompanyRequest $request): JsonResponse
    {
        $company = $this->service->create($request->user(), $request->validated());

        return (new CompanyResource($company->load('city', 'sector')))->response()->setStatusCode(201);
    }

    public function show(Request $request, Company $company): CompanyResource
    {
        Gate::authorize('manage', $company);

        return new CompanyResource($company->load(['city', 'sector', 'activeMembers', 'documents', 'verifications']));
    }

    public function update(StoreCompanyRequest $request, Company $company): CompanyResource
    {
        Gate::authorize('administer', $company);

        $data = $request->validated();

        // Changer la raison sociale ou le n° d'immatriculation d'une entreprise vérifiée impose une nouvelle vérification
        if ($company->isVerified() && (isset($data['legal_name']) && $data['legal_name'] !== $company->legal_name
            || isset($data['registration_number']) && $data['registration_number'] !== $company->registration_number)) {
            throw ValidationException::withMessages([
                'legal_name' => 'La raison sociale et le numéro d’immatriculation d’une entreprise vérifiée ne peuvent être modifiés que par le support.',
            ]);
        }

        $company->update($data);

        return new CompanyResource($company->load('city', 'sector'));
    }

    /** Rattacher un recruteur existant (par e-mail) à l'entreprise. */
    public function addMember(Request $request, Company $company): JsonResponse
    {
        Gate::authorize('administer', $company);

        $data = $request->validate([
            'email' => ['required', 'email', 'exists:users,email'],
            'role' => ['required', Rule::in([CompanyMemberRole::Admin->value, CompanyMemberRole::Recruiter->value])],
        ]);

        $user = User::where('email', strtolower($data['email']))->firstOrFail();
        $this->service->addMember($company, $user, CompanyMemberRole::from($data['role']), $request->user());

        return response()->json(['message' => 'Recruteur rattaché à l’entreprise.'], 201);
    }

    public function removeMember(Request $request, Company $company, User $user): JsonResponse
    {
        Gate::authorize('administer', $company);

        if ($user->companyRole($company) === CompanyMemberRole::Owner) {
            throw ValidationException::withMessages(['user' => 'Le propriétaire ne peut pas être retiré.']);
        }

        $company->members()->updateExistingPivot($user->id, ['status' => CompanyMemberStatus::Revoked->value]);
        AuditLogger::log('company.member_revoked', $company, [], ['user_id' => $user->id]);

        return response()->json(null, 204);
    }
}
