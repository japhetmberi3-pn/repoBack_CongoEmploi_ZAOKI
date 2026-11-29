<?php

namespace App\Enums;

enum ProfileVisibility: string
{
    use EnumHelpers;

    case Private = 'private';
    case VerifiedRecruiters = 'verified_recruiters';
    case Public = 'public';

    public function label(): string
    {
        return match ($this) {
            self::Private => 'Privé',
            self::VerifiedRecruiters => 'Recruteurs vérifiés',
            self::Public => 'Public',
        };
    }
}
