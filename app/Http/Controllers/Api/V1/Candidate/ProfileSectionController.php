<?php

namespace App\Http\Controllers\Api\V1\Candidate;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * CRUD des sections du parcours : formations, expériences, langues, certifications.
 * Route : /candidate/profile/{section}/{id?}
 */
class ProfileSectionController extends CandidateController
{
    private function relation(string $section): string
    {
        return match ($section) {
            'educations' => 'educations',
            'experiences' => 'experiences',
            'languages' => 'languages',
            'certifications' => 'certifications',
            default => abort(404),
        };
    }

    private function rules(string $section): array
    {
        return match ($section) {
            'educations' => [
                'institution' => ['required', 'string', 'max:200'],
                'degree' => ['required', 'string', 'max:200'],
                'field_of_study' => ['nullable', 'string', 'max:200'],
                'level' => ['nullable', 'string', 'max:30'],
                'start_date' => ['nullable', 'date'],
                'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
                'is_current' => ['boolean'],
                'description' => ['nullable', 'string', 'max:2000'],
            ],
            'experiences' => [
                'title' => ['required', 'string', 'max:200'],
                'company_name' => ['required', 'string', 'max:200'],
                'location' => ['nullable', 'string', 'max:200'],
                'contract_type' => ['nullable', 'string', 'max:30'],
                'start_date' => ['required', 'date', 'before_or_equal:today'],
                'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
                'is_current' => ['boolean'],
                'description' => ['nullable', 'string', 'max:3000'],
            ],
            'languages' => [
                'language' => ['required', 'string', 'max:50'],
                'level' => ['required', Rule::in(['basic', 'intermediate', 'fluent', 'native'])],
            ],
            'certifications' => [
                'name' => ['required', 'string', 'max:200'],
                'issuer' => ['nullable', 'string', 'max:200'],
                'issued_at' => ['nullable', 'date'],
                'expires_at' => ['nullable', 'date', 'after_or_equal:issued_at'],
                'credential_url' => ['nullable', 'url:http,https', 'max:255'],
            ],
        };
    }

    public function index(Request $request, string $section): JsonResponse
    {
        return response()->json(['data' => $this->profile($request)->{$this->relation($section)}]);
    }

    public function store(Request $request, string $section): JsonResponse
    {
        $data = $request->validate($this->rules($section));
        $item = $this->profile($request)->{$this->relation($section)}()->create($data);

        return response()->json(['data' => $item], 201);
    }

    public function update(Request $request, string $section, int $id): JsonResponse
    {
        // La recherche via la relation garantit que l'élément appartient au candidat (anti-IDOR)
        $item = $this->profile($request)->{$this->relation($section)}()->findOrFail($id);
        $item->update($request->validate(array_map(
            fn ($rules) => ['sometimes', ...$rules],
            $this->rules($section),
        )));

        return response()->json(['data' => $item]);
    }

    public function destroy(Request $request, string $section, int $id): JsonResponse
    {
        $this->profile($request)->{$this->relation($section)}()->findOrFail($id)->delete();

        return response()->json(null, 204);
    }
}
