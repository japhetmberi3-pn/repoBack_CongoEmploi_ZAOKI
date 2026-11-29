<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\JobOfferStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\JobOfferResource;
use App\Models\JobOffer;
use App\Services\JobOfferService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class JobModerationController extends Controller
{
    public function __construct(private JobOfferService $service) {}

    /** File de modération (par défaut : offres en attente). */
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate(['status' => ['nullable', Rule::enum(JobOfferStatus::class)]]);

        $jobs = JobOffer::where('status', $request->input('status', JobOfferStatus::Pending->value))
            ->with(['company', 'city', 'author'])
            ->oldest('submitted_at')
            ->paginate(30);

        return JobOfferResource::collection($jobs);
    }

    public function show(JobOffer $jobOffer): JobOfferResource
    {
        return new JobOfferResource($jobOffer->load(['company', 'city', 'sector', 'skills', 'statusHistories.actor']));
    }

    /** Publier, rejeter, suspendre ou remettre en brouillon — motif obligatoire sauf publication. */
    public function moderate(Request $request, JobOffer $jobOffer): JobOfferResource
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['published', 'rejected', 'suspended', 'draft', 'closed'])],
            'reason' => ['required_unless:status,published', 'nullable', 'string', 'min:5', 'max:2000'],
        ]);

        $job = $this->service->moderate($jobOffer->load('company'), JobOfferStatus::from($data['status']), $request->user(), $data['reason'] ?? null);

        return new JobOfferResource($job);
    }
}
