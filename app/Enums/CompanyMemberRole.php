<?php

namespace App\Enums;

enum CompanyMemberRole: string
{
    use EnumHelpers;

    case Owner = 'owner';
    case Admin = 'admin';
    case Recruiter = 'recruiter';

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Propriétaire',
            self::Admin => 'Administrateur',
            self::Recruiter => 'Recruteur',
        };
    }
}
