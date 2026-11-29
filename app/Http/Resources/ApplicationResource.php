<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ApplicationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $isCandidate = $request->user()?->candidateProfile?->id === $this->candidate_profile_id;

        return [
            'id' => $this->id,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'is_final' => $this->status?->isFinal(),
            'allowed_transitions' => $this->when(! $isCandidate, fn () => array_map(fn ($s) => $s->value, $this->status->allowedTransitions())),
            'cover_message' => $this->cover_message,
            'job_offer' => new JobOfferResource($this->whenLoaded('jobOffer')),
            'candidate' => $this->when(! $isCandidate && $this->relationLoaded('candidateProfile'), fn () => new CandidateProfileResource($this->candidateProfile)),
            'resume' => new ResumeResource($this->whenLoaded('resume')),
            // Le candidat ne voit que les étapes qui lui sont destinées, sans notes internes
            'history' => $this->whenLoaded('statusHistories', fn () => $this->statusHistories
                ->when($isCandidate, fn ($c) => $c->where('visible_to_candidate', true))
                ->values()
                ->map(fn ($h) => [
                    'from' => $h->from_status?->value,
                    'to' => $h->to_status->value,
                    'to_label' => $h->to_status->label(),
                    'note' => $isCandidate ? null : $h->note,
                    'date' => $h->created_at,
                ])),
            'interviews' => InterviewResource::collection($this->whenLoaded('interviews')),
            'status_changed_at' => $this->status_changed_at,
            'withdrawn_at' => $this->withdrawn_at,
            'created_at' => $this->created_at,
        ];
    }
}
