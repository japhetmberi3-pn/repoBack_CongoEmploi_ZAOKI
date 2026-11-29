<?php

namespace App\Policies;

use App\Models\Interview;
use App\Models\User;

class InterviewPolicy
{
    public function respond(User $user, Interview $interview): bool
    {
        return $user->candidateProfile?->id === $interview->application->candidate_profile_id;
    }

    public function manage(User $user, Interview $interview): bool
    {
        return $user->belongsToCompany($interview->application->jobOffer->company_id);
    }
}
