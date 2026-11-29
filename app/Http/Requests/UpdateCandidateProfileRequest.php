<?php

namespace App\Http\Requests;

use App\Enums\Availability;
use App\Enums\EducationLevel;
use App\Enums\ProfileVisibility;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCandidateProfileRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'first_name' => ['sometimes', 'required', 'string', 'max:100'],
            'last_name' => ['sometimes', 'required', 'string', 'max:100'],
            'headline' => ['nullable', 'string', 'max:150'],
            'bio' => ['nullable', 'string', 'max:3000'],
            'phone' => ['nullable', 'string', 'regex:/^\+?[0-9 ]{8,20}$/'],
            'whatsapp' => ['nullable', 'string', 'regex:/^\+?[0-9 ]{8,20}$/'],
            'city_id' => ['nullable', 'integer', Rule::exists('cities', 'id')->where('is_active', true)],
            'address' => ['nullable', 'string', 'max:255'],
            'birth_date' => ['nullable', 'date', 'before:-14 years'],
            'availability' => ['nullable', Rule::enum(Availability::class)],
            'education_level' => ['nullable', Rule::enum(EducationLevel::class)],
            'years_of_experience' => ['nullable', 'integer', 'min:0', 'max:60'],
            'visibility' => ['sometimes', Rule::enum(ProfileVisibility::class)],
            'contact_consent' => ['sometimes', 'boolean'],
            'portfolio_links' => ['nullable', 'array', 'max:10'],
            'portfolio_links.*.label' => ['required', 'string', 'max:50'],
            'portfolio_links.*.url' => ['required', 'url:http,https', 'max:255'],
        ];
    }
}
