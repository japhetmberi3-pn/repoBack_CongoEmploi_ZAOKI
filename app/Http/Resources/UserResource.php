<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $isSelfOrAdmin = $request->user()?->id === $this->id || $request->user()?->hasPermission('users.manage');

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->when($isSelfOrAdmin, $this->email),
            'phone' => $this->when($isSelfOrAdmin, $this->phone),
            'account_type' => $this->account_type?->value,
            'status' => $this->when($isSelfOrAdmin, $this->status?->value),
            'email_verified' => $this->email_verified_at !== null,
            'roles' => $this->whenLoaded('roles', fn () => $this->roles->pluck('name')),
            'timezone' => $this->timezone,
            'created_at' => $this->created_at,
        ];
    }
}
