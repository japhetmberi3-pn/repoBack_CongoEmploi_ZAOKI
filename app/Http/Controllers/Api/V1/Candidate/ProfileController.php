<?php

namespace App\Http\Controllers\Api\V1\Candidate;

use App\Http\Requests\UpdateCandidateProfileRequest;
use App\Http\Resources\CandidateProfileResource;
use Illuminate\Http\Request;

class ProfileController extends CandidateController
{
    private const RELATIONS = ['city', 'skills', 'educations', 'experiences', 'languages', 'certifications', 'resumes'];

    public function show(Request $request): CandidateProfileResource
    {
        return new CandidateProfileResource($this->profile($request)->load(self::RELATIONS));
    }

    public function update(UpdateCandidateProfileRequest $request): CandidateProfileResource
    {
        $profile = $this->profile($request);
        $profile->update($request->validated());

        if ($request->hasAny(['first_name', 'last_name'])) {
            $request->user()->update(['name' => $profile->fullName()]);
        }

        return new CandidateProfileResource($profile->load(self::RELATIONS));
    }
}
