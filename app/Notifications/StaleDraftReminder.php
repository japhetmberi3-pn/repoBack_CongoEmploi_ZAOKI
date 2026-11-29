<?php

namespace App\Notifications;

use App\Models\JobOffer;

class StaleDraftReminder extends BaseNotification
{
    public function __construct(public JobOffer $jobOffer, public int $purgeInDays) {}

    protected function event(): string
    {
        return 'draft_reminder';
    }

    protected function title(): string
    {
        return 'Un brouillon d’offre vous attend';
    }

    protected function body(): string
    {
        return "Le brouillon « {$this->jobOffer->title} » n'a pas été modifié depuis longtemps. Soumettez-le à la modération, sinon il sera supprimé automatiquement dans {$this->purgeInDays} jours.";
    }

    protected function actionUrl(): ?string
    {
        return $this->frontend("recruteur/offres/{$this->jobOffer->id}");
    }

    protected function payload(): array
    {
        return ['job_offer_id' => $this->jobOffer->id];
    }
}
