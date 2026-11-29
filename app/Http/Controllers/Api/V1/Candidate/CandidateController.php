<?php

namespace App\Http\Controllers\Api\V1\Candidate;

use App\Http\Controllers\Controller;
use App\Models\CandidateProfile;
use Illuminate\Http\Request;

abstract class CandidateController extends Controller
{
    protected function profile(Request $request): CandidateProfile
    {
        $profile = $request->user()->candidateProfile;

        abort_unless($profile, 403, "Aucun profil candidat n'est associé à ce compte.");

        return $profile;
    }
}
