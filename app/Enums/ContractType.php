<?php

namespace App\Enums;

enum ContractType: string
{
    use EnumHelpers;

    case Cdi = 'cdi';
    case Cdd = 'cdd';
    case Internship = 'internship';
    case Apprenticeship = 'apprenticeship';
    case Freelance = 'freelance';
    case Interim = 'interim';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Cdi => 'CDI',
            self::Cdd => 'CDD',
            self::Internship => 'Convention de stage',
            self::Apprenticeship => 'Contrat d\'alternance',
            self::Freelance => 'Freelance / prestation',
            self::Interim => 'Intérim',
            self::Other => 'Autre',
        };
    }
}
