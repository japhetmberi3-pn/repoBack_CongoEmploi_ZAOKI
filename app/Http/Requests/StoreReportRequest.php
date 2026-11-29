<?php

namespace App\Http\Requests;

use App\Enums\ReportCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreReportRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'reportable_type' => ['required', Rule::in(['job_offer', 'company', 'user'])],
            'reportable_id' => ['required', 'integer', 'min:1'],
            'category' => ['required', Rule::enum(ReportCategory::class)],
            'description' => ['required', 'string', 'min:10', 'max:3000'],
        ];
    }
}
