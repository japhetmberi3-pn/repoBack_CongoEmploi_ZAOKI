<?php

namespace App\Http\Controllers\Api\V1\Recruiter;

use App\Enums\ApplicationStatus;
use App\Enums\InterviewStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreInterviewRequest;
use App\Http\Resources\InterviewResource;
use App\Models\Application;
use App\Models\Interview;
use App\Notifications\InterviewScheduled;
use App\Notifications\InterviewUpdated;
use App\Services\ApplicationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class InterviewController extends Controller
{
    public function __construct(private ApplicationService $applications) {}

    public function store(StoreInterviewRequest $request, Application $application): JsonResponse
    {
        Gate::authorize('manageAsRecruiter', $application);

        if ($application->status->isFinal()) {
            throw ValidationException::withMessages(['application' => 'Cette candidature est clôturée.']);
        }

        $interview = DB::transaction(function () use ($request, $application) {
            if ($application->status !== ApplicationStatus::Interview && $application->status->canTransitionTo(ApplicationStatus::Interview)) {
                $this->applications->changeStatus($application, ApplicationStatus::Interview, $request->user());
            }

            $interview = new Interview($request->validated());
            $interview->application()->associate($application);
            $interview->proposed_by = $request->user()->id;
            $interview->status = InterviewStatus::Proposed;
            $interview->save();

            return $interview;
        });

        $application->candidateProfile->user->notify(new InterviewScheduled($interview));

        return (new InterviewResource($interview))->response()->setStatusCode(201);
    }

    /** Reporter (nouvelle date), annuler (motif obligatoire) ou marquer comme terminé. */
    public function update(Request $request, Interview $interview): InterviewResource
    {
        Gate::authorize('manage', $interview);

        $data = $request->validate([
            'status' => ['sometimes', Rule::in([InterviewStatus::Cancelled->value, InterviewStatus::Completed->value])],
            'cancellation_reason' => ['required_if:status,cancelled', 'nullable', 'string', 'min:5', 'max:1000'],
            'scheduled_at' => ['sometimes', 'date', 'after:now'],
            'duration_minutes' => ['sometimes', 'integer', 'min:10', 'max:480'],
            'location' => ['sometimes', 'nullable', 'string', 'max:255'],
            'meeting_url' => ['sometimes', 'nullable', 'url:https', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'instructions' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);

        if (! $interview->status->isOpen()) {
            throw ValidationException::withMessages([
                'status' => "Entretien « {$interview->status->label()} » : il ne peut plus être modifié. Proposez un nouvel entretien si besoin.",
            ]);
        }

        $rescheduled = isset($data['scheduled_at']) && ! $interview->scheduled_at->equalTo(now()->parse($data['scheduled_at']));
        $interview->fill(collect($data)->except(['status', 'cancellation_reason'])->all());

        if (isset($data['status'])) {
            $interview->status = InterviewStatus::from($data['status']);

            if ($interview->status === InterviewStatus::Cancelled) {
                $interview->cancellation_reason = $data['cancellation_reason'];
                $interview->cancelled_by = $request->user()->id;
            }
        } elseif ($rescheduled) {
            // Report : le candidat doit confirmer le nouveau créneau
            $interview->status = InterviewStatus::Proposed;
            $interview->responded_at = null;
        }

        $interview->save();

        if ($interview->status === InterviewStatus::Cancelled || ($rescheduled && ! isset($data['status']))) {
            $interview->application->candidateProfile->user->notify(new InterviewUpdated($interview));
        }

        return new InterviewResource($interview);
    }
}
