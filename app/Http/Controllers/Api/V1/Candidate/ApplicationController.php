<?php

namespace App\Http\Controllers\Api\V1\Candidate;

use App\Http\Requests\StoreApplicationRequest;
use App\Http\Resources\ApplicationResource;
use App\Models\Application;
use App\Models\JobOffer;
use App\Services\ApplicationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class ApplicationController extends CandidateController
{
    public function __construct(private ApplicationService $service) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $applications = $this->profile($request)->applications()
            ->with(['jobOffer.company', 'jobOffer.city', 'resume'])
            ->latest()
            ->paginate(20);

        return ApplicationResource::collection($applications);
    }

    public function store(StoreApplicationRequest $request): JsonResponse
    {
        $profile = $this->profile($request);
        $job = JobOffer::findOrFail($request->integer('job_offer_id'));
        $resume = $request->filled('resume_id')
            ? $profile->resumes()->findOrFail($request->integer('resume_id'))
            : null;

        $application = $this->service->apply($profile, $job, $resume, $request->input('cover_message'));

        return (new ApplicationResource($application->load('jobOffer.company', 'resume', 'statusHistories')))
            ->response()->setStatusCode(201);
    }

    public function show(Request $request, Application $application): ApplicationResource
    {
        Gate::authorize('viewAsCandidate', $application);

        return new ApplicationResource($application->load(['jobOffer.company', 'jobOffer.city', 'resume', 'statusHistories', 'interviews']));
    }

    public function withdraw(Request $request, Application $application): ApplicationResource
    {
        Gate::authorize('viewAsCandidate', $application);
        $request->validate(['reason' => ['nullable', 'string', 'max:1000']]);

        $this->service->withdraw($application, $request->user(), $request->input('reason'));

        return new ApplicationResource($application->load('statusHistories'));
    }
}
