<?php

namespace App\Http\Requests;

use App\Enums\InterviewMode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInterviewRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'scheduled_at' => ['required', 'date', 'after:now'],
            'duration_minutes' => ['sometimes', 'integer', 'min:10', 'max:480'],
            'mode' => ['required', Rule::enum(InterviewMode::class)],
            'location' => ['required_if:mode,in_person', 'nullable', 'string', 'max:255'],
            'meeting_url' => ['required_if:mode,video', 'nullable', 'url:https', 'max:255'],
            'phone' => ['required_if:mode,phone', 'nullable', 'string', 'regex:/^\+?[0-9 ]{8,20}$/'],
            'instructions' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
