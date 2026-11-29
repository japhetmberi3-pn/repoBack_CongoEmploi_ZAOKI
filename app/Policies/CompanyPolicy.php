<?php

namespace App\Policies;

use App\Enums\CompanyMemberRole;
use App\Models\Company;
use App\Models\User;

class CompanyPolicy
{
    /** Membre actif de l'entreprise : consulter, gérer les offres, déposer des justificatifs. */
    public function manage(User $user, Company $company): bool
    {
        return $user->belongsToCompany($company);
    }

    /** Modifier la fiche, gérer les membres : propriétaire ou administrateur de l'entreprise. */
    public function administer(User $user, Company $company): bool
    {
        return in_array($user->companyRole($company), [CompanyMemberRole::Owner, CompanyMemberRole::Admin], true);
    }

    public function verify(User $user, Company $company): bool
    {
        return $user->hasPermission('companies.verify');
    }
}
