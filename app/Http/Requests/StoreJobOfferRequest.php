<?php

namespace App\Http\Requests;

use App\Enums\ContractType;
use App\Enums\EducationLevel;
use App\Enums\JobOfferType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreJobOfferRequest extends FormRequest
{
    public function rules(): array
    {
        $creating = $this->isMethod('post');
        $required = $creating ? 'required' : 'sometimes';

        return [
            'company_id' => [$creating ? 'required' : 'prohibited', 'integer', 'exists:companies,id'],
            'title' => [$required, 'string', 'min:5', 'max:150'],
            'summary' => ['nullable', 'string', 'max:500'],
            'description' => [$required, 'string', 'min:30', 'max:20000'],
            'type' => [$required, Rule::enum(JobOfferType::class)],
            'contract_type' => ['nullable', Rule::enum(ContractType::class)],
            'city_id' => ['nullable', 'integer', Rule::exists('cities', 'id')->where('is_active', true)],
            'sector_id' => ['nullable', 'integer', 'exists:sectors,id'],
            'location' => ['nullable', 'string', 'max:255'],
            'is_remote' => ['sometimes', 'boolean'],
            'education_level' => ['nullable', Rule::enum(EducationLevel::class)],
            'min_experience_years' => ['nullable', 'integer', 'min:0', 'max:40'],
            'salary_min' => ['nullable', 'integer', 'min:0'],
            'salary_max' => ['nullable', 'integer', 'min:0', 'gte:salary_min'],
            'salary_currency' => ['sometimes', Rule::in(['XAF', 'EUR', 'USD'])],
            'salary_period' => ['nullable', Rule::in(['month', 'day', 'hour', 'mission'])],
            'positions' => ['sometimes', 'integer', 'min:1', 'max:500'],
            // Nombre de candidatures acceptées (null = illimité) ; ne peut pas descendre sous les candidatures déjà reçues
            'max_applications' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:100000',
                'min:'.max(1, (int) $this->route('jobOffer')?->applications_count)],
            'expires_at' => ['nullable', 'date', 'after:today'],
            'skills' => ['sometimes', 'array', 'max:20'],
            'skills.*' => ['string', 'max:60'],
        ];
    }
}
