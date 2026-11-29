<?php

namespace App\Policies;

use App\Models\Application;
use App\Models\User;

class ApplicationPolicy
{
    public function viewAsCandidate(User $user, Application $application): bool
    {
        return $user->candidateProfile?->id === $application->candidate_profile_id;
    }

    /** Le recruteur ne voit que les candidatures de ses propres offres. */
    public function manageAsRecruiter(User $user, Application $application): bool
    {
        return $user->belongsToCompany($application->jobOffer->company_id);
    }
}
