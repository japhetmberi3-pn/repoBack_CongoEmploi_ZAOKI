<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

class JobOfferResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $isManager = (bool) $request->user()?->belongsToCompany($this->company_id)
            || (bool) $request->user()?->hasPermission('jobs.moderate');

        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'title' => $this->title,
            // Données SEO pour les pages publiques
            'summary' => $this->summary ?? Str::limit(strip_tags($this->description), 200),
            'description' => $this->description,
            'type' => $this->type?->value,
            'type_label' => $this->type?->label(),
            'contract_type' => $this->contract_type?->value,
            'contract_type_label' => $this->contract_type?->label(),
            'company' => new CompanyResource($this->whenLoaded('company')),
            'city' => new ReferenceResource($this->whenLoaded('city')),
            'sector' => new ReferenceResource($this->whenLoaded('sector')),
            'location' => $this->location,
            'is_remote' => $this->is_remote,
            'education_level' => $this->education_level?->value,
            'min_experience_years' => $this->min_experience_years,
            'salary' => $this->salary_min || $this->salary_max ? [
                'min' => $this->salary_min,
                'max' => $this->salary_max,
                'currency' => $this->salary_currency,
                'period' => $this->salary_period,
            ] : null,
            'positions' => $this->positions,
            'max_applications' => $this->max_applications,
            'places_left' => $this->placesLeft(),
            'is_full' => $this->isFull(),
            'filled_at' => $this->filled_at,
            'skills' => ReferenceResource::collection($this->whenLoaded('skills')),
            'published_at' => $this->published_at,
            'expires_at' => $this->expires_at,
            'is_open' => $this->isOpenForApplications(),
            // Champs réservés au recruteur / modérateur
            'status' => $this->when($isManager, $this->status?->value),
            'status_label' => $this->when($isManager, fn () => $this->status?->label()),
            'moderation_reason' => $this->when($isManager, $this->moderation_reason),
            'applications_count' => $this->when($isManager && isset($this->applications_count), $this->applications_count),
            'views_count' => $this->when($isManager, $this->views_count),
            'history' => $this->when($isManager && $this->relationLoaded('statusHistories'), fn () => $this->statusHistories),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
