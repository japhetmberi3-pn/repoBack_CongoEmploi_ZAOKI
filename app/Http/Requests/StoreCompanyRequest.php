<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCompanyRequest extends FormRequest
{
    public function rules(): array
    {
        $required = $this->isMethod('post') ? 'required' : 'sometimes';

        return [
            'legal_name' => [$required, 'string', 'max:200'],
            'public_name' => [$required, 'string', 'max:150'],
            'registration_number' => ['nullable', 'string', 'max:100'],
            'sector_id' => ['nullable', 'integer', 'exists:sectors,id'],
            'description' => ['nullable', 'string', 'max:5000'],
            'address' => ['nullable', 'string', 'max:255'],
            'city_id' => ['nullable', 'integer', Rule::exists('cities', 'id')->where('is_active', true)],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'regex:/^\+?[0-9 ]{8,20}$/'],
            'whatsapp' => ['nullable', 'string', 'regex:/^\+?[0-9 ]{8,20}$/'],
            'website' => ['nullable', 'url:http,https', 'max:255'],
            'size_range' => ['nullable', Rule::in(['1-10', '11-50', '51-200', '201-500', '500+'])],
        ];
    }
}
