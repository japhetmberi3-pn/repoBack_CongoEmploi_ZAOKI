<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums;
use App\Http\Controllers\Controller;
use App\Models\City;
use App\Models\Sector;
use App\Models\Skill;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Référentiels publics utilisés par les formulaires du frontend. */
class ReferenceController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => [
                'cities' => City::where('is_active', true)->orderBy('name')->get(['id', 'name', 'slug', 'department_id']),
                'sectors' => Sector::where('is_active', true)->orderBy('name')->get(['id', 'name', 'slug']),
                'job_offer_types' => Enums\JobOfferType::options(),
                'contract_types' => Enums\ContractType::options(),
                'education_levels' => Enums\EducationLevel::options(),
                'availabilities' => Enums\Availability::options(),
                'profile_visibilities' => Enums\ProfileVisibility::options(),
                'application_statuses' => Enums\ApplicationStatus::options(),
                'interview_modes' => Enums\InterviewMode::options(),
                'report_categories' => Enums\ReportCategory::options(),
                'company_document_types' => Enums\CompanyDocumentType::options(),
                'interview_statuses' => Enums\InterviewStatus::options(),
                'invoice_statuses' => Enums\InvoiceStatus::options(),
                // Procédure de vérification (§ 3.1) : justificatifs exigés, formats et taille acceptés
                'company_verification' => [
                    'required_documents' => collect(config('zaoki.verification.required_documents'))
                        ->map(fn ($t) => ['value' => $t, 'label' => Enums\CompanyDocumentType::tryFrom($t)?->label() ?? $t])->values(),
                    'optional_documents' => collect(config('zaoki.verification.optional_documents'))
                        ->map(fn ($t) => ['value' => $t, 'label' => Enums\CompanyDocumentType::tryFrom($t)?->label() ?? $t])->values(),
                    'accepted_formats' => ['pdf', 'jpg', 'jpeg', 'png'],
                    'max_size_kb' => (int) config('zaoki.uploads.document_max_kb'),
                ],
            ],
        ]);
    }

    /** Autocomplétion des compétences. */
    public function skills(Request $request): JsonResponse
    {
        $request->validate(['q' => ['nullable', 'string', 'max:60']]);

        $skills = Skill::where('is_validated', true)
            ->when($request->q, fn ($q, $term) => $q->where('name', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%'))
            ->orderBy('name')
            ->limit(30)
            ->get(['id', 'name', 'slug']);

        return response()->json(['data' => $skills]);
    }
}
