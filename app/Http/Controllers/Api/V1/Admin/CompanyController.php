<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\CompanyDocumentStatus;
use App\Enums\CompanyVerificationStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\ReasonRequest;
use App\Http\Resources\CompanyDocumentResource;
use App\Http\Resources\CompanyResource;
use App\Models\Company;
use App\Models\CompanyDocument;
use App\Services\AuditLogger;
use App\Services\CompanyService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class CompanyController extends Controller
{
    public function __construct(private CompanyService $service) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'verification_status' => ['nullable', Rule::enum(CompanyVerificationStatus::class)],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $companies = Company::query()
            ->when($request->verification_status, fn ($q, $s) => $q->where('verification_status', $s))
            ->when($request->q ? '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $request->q).'%' : null, fn ($q, $t) => $q->where(fn ($w) => $w->where('public_name', 'like', $t)->orWhere('legal_name', 'like', $t)))
            ->with(['city', 'sector'])
            ->withCount(['documents', 'jobOffers'])
            ->latest()
            ->paginate(30);

        return CompanyResource::collection($companies);
    }

    public function show(Company $company): CompanyResource
    {
        return new CompanyResource($company->load(['city', 'sector', 'activeMembers', 'documents', 'verifications.actor']));
    }

    /** Décision de vérification : verified | rejected | suspended | pending — motif obligatoire. */
    public function verify(Request $request, Company $company): CompanyResource
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['verified', 'rejected', 'suspended', 'pending'])],
            'reason' => ['required', 'string', 'min:5', 'max:2000'],
        ]);

        $this->service->decideVerification($company, CompanyVerificationStatus::from($data['status']), $request->user(), $data['reason']);

        return new CompanyResource($company->load('verifications'));
    }

    /** Dérogation : autoriser / retirer la publication sans vérification. */
    public function togglePublishingException(ReasonRequest $request, Company $company): CompanyResource
    {
        $request->validate(['enabled' => ['required', 'boolean']]);

        $old = $company->can_publish_unverified;
        $company->can_publish_unverified = $request->boolean('enabled');
        $company->save();

        AuditLogger::log('company.publishing_exception', $company, ['can_publish_unverified' => $old], ['can_publish_unverified' => $company->can_publish_unverified], $request->reason);

        return new CompanyResource($company);
    }

    public function reviewDocument(Request $request, CompanyDocument $document): CompanyDocumentResource
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['approved', 'rejected', 'to_renew'])],
            'reason' => ['required_unless:status,approved', 'nullable', 'string', 'max:2000'],
        ]);

        return new CompanyDocumentResource(
            $this->service->reviewDocument($document, CompanyDocumentStatus::from($data['status']), $request->user(), $data['reason'] ?? null)
        );
    }
}
