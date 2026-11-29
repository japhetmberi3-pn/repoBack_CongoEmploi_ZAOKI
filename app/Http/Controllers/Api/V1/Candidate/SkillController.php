<?php

namespace App\Http\Controllers\Api\V1\Candidate;

use App\Http\Resources\ReferenceResource;
use App\Models\Skill;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class SkillController extends CandidateController
{
    /** Remplace la liste des compétences du candidat. */
    public function sync(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate([
            'skills' => ['present', 'array', 'max:50'],
            'skills.*.name' => ['required', 'string', 'max:60'],
            'skills.*.level' => ['nullable', Rule::in(['beginner', 'intermediate', 'advanced', 'expert'])],
        ]);

        $sync = collect($data['skills'])->mapWithKeys(fn ($s) => [
            Skill::findOrCreateByName($s['name'])->id => ['level' => $s['level'] ?? null],
        ]);

        $profile = $this->profile($request);
        $profile->skills()->sync($sync);

        return ReferenceResource::collection($profile->skills()->get());
    }
}
