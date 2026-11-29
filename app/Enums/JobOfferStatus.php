<?php

namespace App\Enums;

enum JobOfferStatus: string
{
    use EnumHelpers;

    case Draft = 'draft';
    case Pending = 'pending';
    case Published = 'published';
    case Rejected = 'rejected';
    case Suspended = 'suspended';
    case Expired = 'expired';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Brouillon',
            self::Pending => 'En attente de modération',
            self::Published => 'Publiée',
            self::Rejected => 'Rejetée',
            self::Suspended => 'Suspendue',
            self::Expired => 'Expirée',
            self::Closed => 'Clôturée',
        };
    }

    /**
     * Workflow autorisé. Toute transition est contrôlée côté serveur.
     *
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Draft => [self::Pending, self::Closed],
            self::Pending => [self::Published, self::Rejected, self::Draft],
            self::Published => [self::Suspended, self::Expired, self::Closed],
            self::Rejected => [self::Draft, self::Pending],
            self::Suspended => [self::Published, self::Closed, self::Draft],
            self::Expired => [self::Draft, self::Pending, self::Closed],
            self::Closed => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedTransitions(), true);
    }

    /** Le recruteur peut encore modifier le contenu de l'offre. */
    public function isEditable(): bool
    {
        return in_array($this, [self::Draft, self::Rejected, self::Expired, self::Suspended], true);
    }
}
