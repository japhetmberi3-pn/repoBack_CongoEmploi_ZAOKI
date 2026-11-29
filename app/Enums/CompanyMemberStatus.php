<?php

namespace App\Enums;

enum CompanyMemberStatus: string
{
    use EnumHelpers;

    case Active = 'active';
    case Pending = 'pending';
    case Revoked = 'revoked';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::Pending => 'En attente',
            self::Revoked => 'Révoquée',
        };
    }
}
