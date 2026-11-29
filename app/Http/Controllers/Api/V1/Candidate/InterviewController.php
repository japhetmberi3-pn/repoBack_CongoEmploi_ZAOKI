<?php

namespace App\Http\Controllers\Api\V1\Candidate;

use App\Enums\InterviewStatus;
use App\Http\Resources\InterviewResource;
use App\Models\Interview;
use App\Notifications\InterviewResponded;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class InterviewController extends CandidateController
{
    /** Le candidat confirme l'entretien, demande un autre créneau ou le décline (commentaire obligatoire sauf confirmation). */
    public function respond(Request $request, Interview $interview): InterviewResource
    {
        Gate::authorize('respond', $interview);

        $data = $request->validate([
            'response' => ['required', Rule::in([InterviewStatus::Confirmed->value, InterviewStatus::RescheduleRequested->value, InterviewStatus::Declined->value])],
            'comment' => ['required_if:response,reschedule_requested,declined', 'nullable', 'string', 'max:1000'],
        ]);

        // Un entretien confirmé peut encore être décliné (empêchement), pas reconfirmé
        $allowed = [InterviewStatus::Proposed, InterviewStatus::RescheduleRequested];
        if ($data['response'] !== InterviewStatus::Confirmed->value) {
            $allowed[] = InterviewStatus::Confirmed;
        }

        if (! in_array($interview->status, $allowed, true) || $interview->scheduled_at->isPast()) {
            throw ValidationException::withMessages(['response' => 'Cette invitation ne peut plus recevoir de réponse.']);
        }

        $interview->status = InterviewStatus::from($data['response']);
        $interview->candidate_comment = $data['comment'] ?? null;
        $interview->responded_at = now();
        $interview->save();

        $members = $interview->application->jobOffer->company->activeMembers()->get();
        Notification::send($members, new InterviewResponded($interview));

        return new InterviewResource($interview);
    }
}
