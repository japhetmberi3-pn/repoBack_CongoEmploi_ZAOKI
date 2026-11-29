<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreApplicationRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'job_offer_id' => ['required', 'integer', 'exists:job_offers,id'],
            'resume_id' => ['nullable', 'integer'],
            'cover_message' => ['nullable', 'string', 'max:3000'],
        ];
    }
}
