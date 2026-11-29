<?php

namespace App\Http\Controllers\Api\V1\Recruiter;

use App\Enums\ApplicationStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateApplicationStatusRequest;
use App\Http\Resources\ApplicationResource;
use App\Models\Application;
use App\Models\JobOffer;
use App\Services\ApplicationService;
use App\Services\PrivateFileService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ApplicationController extends Controller
{
    public function __construct(private ApplicationService $service, private PrivateFileService $files) {}

    /**
     * Candidatures d'une offre possédée uniquement, avec filtres et tri (§ 3.2).
     * Filtres : status (un ou plusieurs, séparés par des virgules), q (nom du candidat), city, education_level,
     * has_interview. Tri : newest (défaut), oldest, status, name.
     */
    public function index(Request $request, JobOffer $jobOffer): AnonymousResourceCollection
    {
        Gate::authorize('manage', $jobOffer);
        $request->validate([
            'status' => ['nullable', 'string', 'max:200'],
            'q' => ['nullable', 'string', 'max:100'],
            'city' => ['nullable', 'integer'],
            'education_level' => ['nullable', 'string', 'max:30'],
            'has_interview' => ['nullable', 'boolean'],
            'sort' => ['nullable', Rule::in(['newest', 'oldest', 'status', 'name'])],
            'per_page' => ['nullable', 'integer', 'min:5', 'max:100'],
        ]);

        $statuses = collect(explode(',', (string) $request->status))->filter()
            ->map(fn ($s) => ApplicationStatus::tryFrom(trim($s))?->value)->filter()->values();
        $term = $request->q ? '%'.str_replace(['%', '_'], ['\%', '\_'], $request->q).'%' : null;

        $applications = $jobOffer->applications()
            ->select('applications.*')
            ->when($statuses->isNotEmpty(), fn ($q) => $q->whereIn('applications.status', $statuses))
            ->when($term || $request->city || $request->education_level || $request->sort === 'name', fn ($q) => $q
                ->join('candidate_profiles as cp', 'cp.id', '=', 'applications.candidate_profile_id'))
            ->when($term, fn ($q) => $q->where(fn ($w) => $w->where('cp.first_name', 'like', $term)->orWhere('cp.last_name', 'like', $term)))
            ->when($request->city, fn ($q, $city) => $q->where('cp.city_id', $city))
            ->when($request->education_level, fn ($q, $level) => $q->where('cp.education_level', $level))
            ->when($request->has('has_interview'), fn ($q) => $request->boolean('has_interview')
                ? $q->whereHas('interviews') : $q->whereDoesntHave('interviews'))
            ->when($request->input('sort', 'newest'), fn ($q, $sort) => match ($sort) {
                'oldest' => $q->oldest('applications.created_at'),
                'status' => $q->orderByRaw("FIELD(applications.status, 'received','reviewing','shortlisted','interview','accepted','rejected','withdrawn')")->latest('applications.created_at'),
                'name' => $q->orderBy('cp.last_name')->orderBy('cp.first_name'),
                default => $q->latest('applications.created_at'),
            })
            ->with(['candidateProfile.user', 'candidateProfile.city', 'candidateProfile.skills', 'resume'])
            ->withCount('interviews')
            ->paginate($request->integer('per_page', 20))
            ->withQueryString();

        return ApplicationResource::collection($applications)->additional([
            'meta' => ['counts_by_status' => $jobOffer->applications()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')],
        ]);
    }

    public function show(Request $request, Application $application): ApplicationResource
    {
        Gate::authorize('manageAsRecruiter', $application);

        return new ApplicationResource($application->load([
            'jobOffer', 'resume', 'statusHistories', 'interviews',
            'candidateProfile.user', 'candidateProfile.city', 'candidateProfile.skills',
            'candidateProfile.educations', 'candidateProfile.experiences', 'candidateProfile.languages',
            'candidateProfile.certifications',
        ]));
    }

    public function updateStatus(UpdateApplicationStatusRequest $request, Application $application): ApplicationResource
    {
        Gate::authorize('manageAsRecruiter', $application);

        $this->service->changeStatus(
            $application,
            ApplicationStatus::from($request->input('status')),
            $request->user(),
            $request->input('note'),
            $request->boolean('visible_to_candidate', true),
        );

        return new ApplicationResource($application->load('statusHistories'));
    }

    /** CV tel qu'envoyé au moment de la candidature. */
    public function downloadResume(Request $request, Application $application): StreamedResponse
    {
        Gate::authorize('manageAsRecruiter', $application);

        $resume = $application->resume;
        $path = $application->resume_snapshot_path ?? $resume?->path;
        abort_unless($path, 404, 'CV indisponible.');

        $name = 'CV-'.str($application->candidateProfile->fullName())->slug().'.'.pathinfo($path, PATHINFO_EXTENSION);

        return $this->files->download($resume?->disk ?? PrivateFileService::DISK, $path, $name);
    }
}
