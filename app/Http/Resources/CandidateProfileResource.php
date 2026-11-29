<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CandidateProfileResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        // Coordonnées visibles seulement si le candidat consent à être contacté (ou si c'est lui-même)
        $isOwner = $request->user()?->id === $this->user_id;
        $showContact = $isOwner || $this->contact_consent;

        return [
            'id' => $this->id,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'headline' => $this->headline,
            'bio' => $this->bio,
            'email' => $this->when($showContact, fn () => $this->user->email),
            'phone' => $this->when($showContact, $this->phone),
            'whatsapp' => $this->when($showContact, $this->whatsapp),
            'whatsapp_link' => $this->when($showContact && $this->whatsapp, fn () => 'https://wa.me/'.preg_replace('/\D/', '', $this->whatsapp)),
            'city' => new ReferenceResource($this->whenLoaded('city')),
            'address' => $this->when($isOwner, $this->address),
            'birth_date' => $this->when($isOwner, $this->birth_date?->toDateString()),
            'availability' => $this->availability?->value,
            'education_level' => $this->education_level?->value,
            'years_of_experience' => $this->years_of_experience,
            'visibility' => $this->visibility?->value,
            'contact_consent' => $this->contact_consent,
            'portfolio_links' => $this->portfolio_links ?? [],
            'skills' => ReferenceResource::collection($this->whenLoaded('skills')),
            'educations' => $this->whenLoaded('educations'),
            'experiences' => $this->whenLoaded('experiences'),
            'languages' => $this->whenLoaded('languages'),
            'certifications' => $this->whenLoaded('certifications'),
            'resumes' => ResumeResource::collection($this->whenLoaded('resumes')),
            'updated_at' => $this->updated_at,
        ];
    }
}
