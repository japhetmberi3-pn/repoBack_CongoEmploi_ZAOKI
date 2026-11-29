<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CompanyDocumentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'company_id' => $this->company_id,
            'type' => $this->type?->value,
            'type_label' => $this->type?->label(),
            'original_name' => $this->original_name,
            'mime_type' => $this->mime_type,
            'size' => $this->size,
            'status' => $this->status?->value,
            'decision_reason' => $this->decision_reason,
            'reviewed_at' => $this->reviewed_at,
            'expires_at' => $this->expires_at?->toDateString(),
            'created_at' => $this->created_at,
        ];
    }
}
