<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReportResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reportable_type' => $this->reportable_type,
            'reportable_id' => $this->reportable_id,
            'reportable' => $this->whenLoaded('reportable', fn () => [
                'id' => $this->reportable?->id,
                'label' => $this->reportable?->title ?? $this->reportable?->public_name ?? $this->reportable?->name,
            ]),
            'category' => $this->category?->value,
            'category_label' => $this->category?->label(),
            'description' => $this->description,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'reporter' => $this->whenLoaded('reporter', fn () => $this->reporter ? ['id' => $this->reporter->id, 'name' => $this->reporter->name] : null),
            'assignee' => $this->whenLoaded('assignee', fn () => $this->assignee ? ['id' => $this->assignee->id, 'name' => $this->assignee->name] : null),
            'resolution' => $this->resolution,
            'resolved_at' => $this->resolved_at,
            'actions' => $this->whenLoaded('actions'),
            'created_at' => $this->created_at,
        ];
    }
}
