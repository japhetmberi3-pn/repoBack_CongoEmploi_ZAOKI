<?php

namespace App\Enums;

enum AccountStatus: string
{
    use EnumHelpers;

    case Active = 'active';
    case Suspended = 'suspended';
    case Locked = 'locked';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Actif',
            self::Suspended => 'Suspendu',
            self::Locked => 'Verrouillé',
        };
    }
}
