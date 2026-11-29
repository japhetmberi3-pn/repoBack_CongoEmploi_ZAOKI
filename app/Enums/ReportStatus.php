<?php

namespace App\Enums;

enum ReportStatus: string
{
    use EnumHelpers;

    case New = 'new';
    case InProgress = 'in_progress';
    case Resolved = 'resolved';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::New => 'Nouveau',
            self::InProgress => 'En cours',
            self::Resolved => 'Résolu',
            self::Rejected => 'Rejeté',
        };
    }
}
