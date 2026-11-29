<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreResumeRequest extends FormRequest
{
    public function rules(): array
    {
        $maxKb = (int) config('zaoki.uploads.resume_max_kb');

        return [
            'title' => ['nullable', 'string', 'max:100'],
            // Contrôle de l'extension ET du type MIME réel du fichier
            'file' => ['required', 'file', "max:$maxKb", 'mimes:pdf,doc,docx', 'mimetypes:application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
            'is_default' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'file.mimes' => 'Le CV doit être un fichier PDF (recommandé) ou Word.',
            'file.mimetypes' => 'Le contenu du fichier ne correspond pas à un PDF ou à un document Word.',
            'file.max' => 'Le CV ne doit pas dépasser :max Ko.',
        ];
    }
}
