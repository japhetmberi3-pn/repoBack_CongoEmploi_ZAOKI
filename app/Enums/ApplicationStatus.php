<?php

namespace App\Enums;

enum ApplicationStatus: string
{
    use EnumHelpers;

    case Received = 'received';
    case Reviewing = 'reviewing';
    case Shortlisted = 'shortlisted';
    case Interview = 'interview';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case Withdrawn = 'withdrawn';

    public function label(): string
    {
        return match ($this) {
            self::Received => 'Reçue',
            self::Reviewing => "En cours d'examen",
            self::Shortlisted => 'Présélectionnée',
            self::Interview => 'Entretien',
            self::Accepted => 'Retenue',
            self::Rejected => 'Refusée',
            self::Withdrawn => 'Retirée',
        };
    }

    /** Transitions possibles pour le recruteur (le retrait est réservé au candidat). */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Received => [self::Reviewing, self::Shortlisted, self::Rejected],
            self::Reviewing => [self::Shortlisted, self::Interview, self::Rejected],
            self::Shortlisted => [self::Interview, self::Accepted, self::Rejected],
            self::Interview => [self::Accepted, self::Rejected, self::Shortlisted],
            self::Accepted, self::Rejected, self::Withdrawn => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedTransitions(), true);
    }

    public function isFinal(): bool
    {
        return in_array($this, [self::Accepted, self::Rejected, self::Withdrawn], true);
    }
}
