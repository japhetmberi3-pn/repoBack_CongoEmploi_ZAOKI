<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CompanyResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $isMember = $user && ($user->belongsToCompany($this->resource) || $user->hasPermission('companies.verify'));

        return [
            'id' => $this->id,
            'public_name' => $this->public_name,
            'legal_name' => $this->when($isMember, $this->legal_name),
            'registration_number' => $this->when($isMember, $this->registration_number),
            'slug' => $this->slug,
            'description' => $this->description,
            'sector' => new ReferenceResource($this->whenLoaded('sector')),
            'city' => new ReferenceResource($this->whenLoaded('city')),
            'address' => $this->address,
            'email' => $this->email,
            'phone' => $this->phone,
            'whatsapp_link' => $this->whatsapp ? 'https://wa.me/'.preg_replace('/\D/', '', $this->whatsapp) : null,
            'website' => $this->website,
            'size_range' => $this->size_range,
            'is_verified' => $this->isVerified(),
            'verification_status' => $this->when($isMember, $this->verification_status?->value),
            'can_publish' => $this->when($isMember, fn () => $this->canPublish()),
            'can_publish_unverified' => $this->when($isMember, $this->can_publish_unverified),
            'my_role' => $this->when($this->pivot !== null, fn () => $this->pivot->role?->value ?? $this->pivot->role),
            'members' => $this->when($isMember && $this->relationLoaded('activeMembers'), fn () => $this->activeMembers->map(fn ($m) => [
                'id' => $m->id, 'name' => $m->name, 'email' => $m->email, 'role' => $m->pivot->role?->value ?? $m->pivot->role,
            ])),
            'documents' => $this->when($isMember && $this->relationLoaded('documents'), fn () => CompanyDocumentResource::collection($this->documents)),
            'verifications' => $this->when($isMember && $this->relationLoaded('verifications'), fn () => $this->verifications),
            'created_at' => $this->created_at,
        ];
    }
}
