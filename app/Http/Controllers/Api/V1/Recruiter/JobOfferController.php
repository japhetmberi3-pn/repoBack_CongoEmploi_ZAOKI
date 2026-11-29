<?php

namespace App\Http\Controllers\Api\V1\Recruiter;

use App\Enums\JobOfferStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreJobOfferRequest;
use App\Http\Resources\JobOfferResource;
use App\Models\Company;
use App\Models\JobOffer;
use App\Services\JobOfferService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class JobOfferController extends Controller
{
    public function __construct(private JobOfferService $service) {}

    /** Offres de toutes les entreprises du recruteur. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'status' => ['nullable', Rule::enum(JobOfferStatus::class)],
            'company_id' => ['nullable', 'integer'],
        ]);

        $companyIds = $request->user()->activeCompanies()->pluck('companies.id');

        $jobs = JobOffer::whereIn('company_id', $companyIds)
            ->when($request->company_id, fn ($q, $id) => $q->where('company_id', $id))
            ->when($request->status, fn ($q, $s) => $q->where('status', $s))
            ->with(['company', 'city'])
            // applications_count est une colonne tenue à jour de façon atomique (hors candidatures retirées)
            ->latest()
            ->paginate(20);

        return JobOfferResource::collection($jobs);
    }

    public function store(StoreJobOfferRequest $request): JsonResponse
    {
        $company = Company::findOrFail($request->integer('company_id'));
        Gate::authorize('manage', $company);

        $job = $this->service->create($request->user(), $company, $request->validated());

        return (new JobOfferResource($job->load('company', 'city', 'sector', 'skills')))->response()->setStatusCode(201);
    }

    /** Prévisualisation complète, y compris pour un brouillon. */
    public function show(Request $request, JobOffer $jobOffer): JobOfferResource
    {
        Gate::authorize('manage', $jobOffer);

        return new JobOfferResource($jobOffer->load(['company', 'city', 'sector', 'skills', 'statusHistories'])->loadCount('applications'));
    }

    public function update(StoreJobOfferRequest $request, JobOffer $jobOffer): JobOfferResource
    {
        Gate::authorize('manage', $jobOffer);

        $this->service->update($jobOffer, $request->validated());

        return new JobOfferResource($jobOffer->load('company', 'city', 'sector', 'skills'));
    }

    public function submit(Request $request, JobOffer $jobOffer): JobOfferResource
    {
        Gate::authorize('manage', $jobOffer);

        return new JobOfferResource($this->service->submit($jobOffer->load('company'), $request->user()));
    }

    public function close(Request $request, JobOffer $jobOffer): JobOfferResource
    {
        Gate::authorize('manage', $jobOffer);
        $request->validate(['reason' => ['nullable', 'string', 'max:1000']]);

        return new JobOfferResource($this->service->close($jobOffer, $request->user(), $request->input('reason')));
    }

    /** Seuls les brouillons sans candidature peuvent être supprimés. */
    public function destroy(Request $request, JobOffer $jobOffer): JsonResponse
    {
        Gate::authorize('manage', $jobOffer);

        abort_unless(
            $jobOffer->status === JobOfferStatus::Draft && ! $jobOffer->applications()->exists(),
            422,
            'Seul un brouillon sans candidature peut être supprimé. Clôturez l’offre à la place.',
        );

        $jobOffer->delete();

        return response()->json(null, 204);
    }
}
