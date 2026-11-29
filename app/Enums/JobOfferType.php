<?php

namespace App\Enums;

enum JobOfferType: string
{
    use EnumHelpers;

    case Job = 'job';
    case Internship = 'internship';
    case FirstJob = 'first_job';
    case Apprenticeship = 'apprenticeship';
    case Mission = 'mission';

    public function label(): string
    {
        return match ($this) {
            self::Job => 'Emploi',
            self::Internship => 'Stage',
            self::FirstJob => 'Premier emploi',
            self::Apprenticeship => 'Alternance',
            self::Mission => 'Mission',
        };
    }
}
