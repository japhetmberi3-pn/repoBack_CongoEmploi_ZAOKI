<?php

namespace App\Enums;

enum CompanyVerificationStatus: string
{
    use EnumHelpers;

    case Unverified = 'unverified';
    case Pending = 'pending';
    case Verified = 'verified';
    case Rejected = 'rejected';
    case Suspended = 'suspended';

    public function label(): string
    {
        return match ($this) {
            self::Unverified => 'Non vérifiée',
            self::Pending => 'En attente',
            self::Verified => 'Vérifiée',
            self::Rejected => 'Rejetée',
            self::Suspended => 'Suspendue',
        };
    }
}
