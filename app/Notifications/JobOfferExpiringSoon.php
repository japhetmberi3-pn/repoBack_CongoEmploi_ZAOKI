<?php

namespace App\Notifications;

use App\Models\JobOffer;

class JobOfferExpiringSoon extends BaseNotification
{
    public function __construct(public JobOffer $jobOffer) {}

    protected function event(): string
    {
        return 'job_expiring';
    }

    protected function title(): string
    {
        return 'Votre offre arrive à expiration';
    }

    protected function body(): string
    {
        $date = $this->jobOffer->expires_at->timezone('Africa/Brazzaville')->format('d/m/Y');

        return "L'offre « {$this->jobOffer->title} » expire le $date. Clôturez-la ou republiez-la si le poste est toujours ouvert.";
    }

    protected function actionUrl(): ?string
    {
        return $this->frontend("recruteur/offres/{$this->jobOffer->id}");
    }

    protected function payload(): array
    {
        return ['job_offer_id' => $this->jobOffer->id, 'expires_at' => $this->jobOffer->expires_at?->toIso8601String()];
    }
}
