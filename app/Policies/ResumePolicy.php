<?php

namespace App\Policies;

use App\Models\Resume;
use App\Models\User;

class ResumePolicy
{
    public function manage(User $user, Resume $resume): bool
    {
        return $user->candidateProfile?->id === $resume->candidate_profile_id;
    }
}
