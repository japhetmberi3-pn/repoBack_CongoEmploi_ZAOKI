<?php

namespace App\Enums;

enum CompanyDocumentStatus: string
{
    use EnumHelpers;

    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case ToRenew = 'to_renew';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'En attente',
            self::Approved => 'Approuvé',
            self::Rejected => 'Rejeté',
            self::ToRenew => 'À renouveler',
        };
    }
}
