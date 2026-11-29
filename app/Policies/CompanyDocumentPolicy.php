<?php

namespace App\Policies;

use App\Models\CompanyDocument;
use App\Models\User;

class CompanyDocumentPolicy
{
    public function download(User $user, CompanyDocument $document): bool
    {
        return $user->belongsToCompany($document->company_id) || $user->hasPermission('companies.verify');
    }

    public function review(User $user, CompanyDocument $document): bool
    {
        return $user->hasPermission('companies.verify');
    }
}
