<?php

namespace App\Policies;

use App\Models\JobOffer;
use App\Models\User;

class JobOfferPolicy
{
    /** Un recruteur n'agit que sur les offres des entreprises auxquelles il est rattaché. */
    public function manage(User $user, JobOffer $jobOffer): bool
    {
        return $user->belongsToCompany($jobOffer->company_id);
    }

    public function moderate(User $user, JobOffer $jobOffer): bool
    {
        return $user->hasPermission('jobs.moderate');
    }
}
