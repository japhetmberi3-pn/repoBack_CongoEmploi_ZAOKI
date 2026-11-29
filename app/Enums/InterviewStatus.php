<?php

namespace App\Enums;

enum InterviewStatus: string
{
    use EnumHelpers;

    case Proposed = 'proposed';
    case Confirmed = 'confirmed';
    case RescheduleRequested = 'reschedule_requested';
    case Declined = 'declined';
    case Cancelled = 'cancelled';
    case Completed = 'completed';

    public function label(): string
    {
        return match ($this) {
            self::Proposed => 'Proposé',
            self::Confirmed => 'Confirmé',
            self::RescheduleRequested => 'Autre créneau demandé',
            self::Declined => 'Décliné par le candidat',
            self::Cancelled => 'Annulé',
            self::Completed => 'Terminé',
        };
    }

    /** Entretien encore à venir (ni annulé, ni décliné, ni terminé). */
    public function isOpen(): bool
    {
        return in_array($this, [self::Proposed, self::Confirmed, self::RescheduleRequested], true);
    }
}
