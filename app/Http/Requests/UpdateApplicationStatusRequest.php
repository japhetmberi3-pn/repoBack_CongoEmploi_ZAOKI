<?php

namespace App\Http\Requests;

use App\Enums\ApplicationStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateApplicationStatusRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            // Le retrait est une action réservée au candidat
            'status' => ['required', Rule::enum(ApplicationStatus::class)->except([ApplicationStatus::Withdrawn, ApplicationStatus::Received])],
            'note' => ['nullable', 'string', 'max:2000'],
            'visible_to_candidate' => ['sometimes', 'boolean'],
        ];
    }
}
