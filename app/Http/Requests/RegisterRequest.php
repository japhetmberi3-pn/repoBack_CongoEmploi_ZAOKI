<?php

namespace App\Http\Requests;

use App\Enums\AccountType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            // Seuls les parcours candidat et recruteur sont ouverts à l'inscription publique
            'account_type' => ['required', Rule::in([AccountType::Candidate->value, AccountType::Recruiter->value])],
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email:rfc', 'max:255', 'unique:users,email'],
            // Téléphone facultatif (point 13 à arbitrer) — format international recommandé
            'phone' => ['nullable', 'string', 'regex:/^\+?[0-9 ]{8,20}$/', 'unique:users,phone'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
            'accept_terms' => ['accepted'],
            'accept_privacy' => ['accepted'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function attributes(): array
    {
        return [
            'first_name' => 'prénom',
            'last_name' => 'nom',
            'email' => 'adresse e-mail',
            'phone' => 'téléphone',
            'password' => 'mot de passe',
            'accept_terms' => "conditions d'utilisation",
            'accept_privacy' => 'politique de confidentialité',
        ];
    }
}
