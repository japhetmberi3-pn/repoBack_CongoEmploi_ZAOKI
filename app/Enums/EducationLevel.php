<?php

namespace App\Enums;

enum EducationLevel: string
{
    use EnumHelpers;

    case None = 'none';
    case Cepe = 'cepe';
    case Bepc = 'bepc';
    case Bac = 'bac';
    case Bac2 = 'bac_2';
    case Licence = 'licence';
    case Master = 'master';
    case Doctorate = 'doctorate';

    public function label(): string
    {
        return match ($this) {
            self::None => 'Sans diplôme',
            self::Cepe => 'CEPE',
            self::Bepc => 'BEPC',
            self::Bac => 'Baccalauréat',
            self::Bac2 => 'Bac+2 (BTS, DUT)',
            self::Licence => 'Licence (Bac+3)',
            self::Master => 'Master (Bac+5)',
            self::Doctorate => 'Doctorat',
        };
    }
}
