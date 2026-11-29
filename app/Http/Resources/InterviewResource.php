<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class InterviewResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'application_id' => $this->application_id,
            'scheduled_at' => $this->scheduled_at,
            'duration_minutes' => $this->duration_minutes,
            'mode' => $this->mode?->value,
            'mode_label' => $this->mode?->label(),
            'location' => $this->location,
            'meeting_url' => $this->meeting_url,
            'phone' => $this->phone,
            'instructions' => $this->instructions,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'candidate_comment' => $this->candidate_comment,
            'cancellation_reason' => $this->cancellation_reason,
            'responded_at' => $this->responded_at,
        ];
    }
}
