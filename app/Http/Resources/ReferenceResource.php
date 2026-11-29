<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Ville, secteur, compétence… */
class ReferenceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return array_filter([
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'level' => $this->pivot?->level,
            'is_required' => $this->pivot?->is_required === null ? null : (bool) $this->pivot->is_required,
        ], fn ($v) => $v !== null);
    }
}
