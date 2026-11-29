<?php

namespace App\Enums;

enum Availability: string
{
    use EnumHelpers;

    case Immediate = 'immediate';
    case Within1Month = 'within_1_month';
    case Within3Months = 'within_3_months';
    case NotAvailable = 'not_available';

    public function label(): string
    {
        return match ($this) {
            self::Immediate => 'Immédiate',
            self::Within1Month => 'Sous 1 mois',
            self::Within3Months => 'Sous 3 mois',
            self::NotAvailable => 'Non disponible',
        };
    }
}
