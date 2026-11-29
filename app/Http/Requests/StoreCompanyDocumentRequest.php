<?php

namespace App\Http\Requests;

use App\Enums\CompanyDocumentType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCompanyDocumentRequest extends FormRequest
{
    public function rules(): array
    {
        $maxKb = (int) config('zaoki.uploads.document_max_kb');

        return [
            'type' => ['required', Rule::enum(CompanyDocumentType::class)],
            'file' => ['required', 'file', "max:$maxKb", 'mimes:pdf,jpg,jpeg,png', 'mimetypes:application/pdf,image/jpeg,image/png'],
            'expires_at' => ['nullable', 'date', 'after:today'],
        ];
    }
}
