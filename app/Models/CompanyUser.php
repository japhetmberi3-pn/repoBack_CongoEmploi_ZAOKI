<?php

namespace App\Models;

use App\Enums\CompanyMemberRole;
use App\Enums\CompanyMemberStatus;
use Illuminate\Database\Eloquent\Relations\Pivot;

class CompanyUser extends Pivot
{
    protected $table = 'company_users';

    public $incrementing = true;

    protected $casts = [
        'role' => CompanyMemberRole::class,
        'status' => CompanyMemberStatus::class,
    ];
}
