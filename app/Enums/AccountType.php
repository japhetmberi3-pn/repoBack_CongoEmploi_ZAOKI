<?php

namespace App\Enums;

enum AccountType: string
{
    use EnumHelpers;

    case Candidate = 'candidate';
    case Recruiter = 'recruiter';
    case Staff = 'staff';

    public function label(): string
    {
        return match ($this) {
            self::Candidate => 'Candidat',
            self::Recruiter => 'Recruteur',
            self::Staff => 'Équipe ZAOKI',
        };
    }
}
