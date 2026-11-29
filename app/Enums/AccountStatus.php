<?php

namespace App\Enums;

enum AccountStatus: string
{
    use EnumHelpers;

    case Active = 'active';
    case Suspended = 'suspended';
    case Locked = 'locked';   // verrouillage temporaire (1 min après 5 échecs)
    case Blocked = 'blocked'; // bloqué après un nouvel échec : déblocage par « mot de passe oublié » ou par l'équipe

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Actif',
            self::Suspended => 'Suspendu',
            self::Locked => 'Verrouillé temporairement',
            self::Blocked => 'Bloqué (trop de tentatives)',
        };
    }
}
