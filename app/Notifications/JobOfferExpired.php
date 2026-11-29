<?php

namespace App\Notifications;

use App\Models\JobOffer;

class JobOfferExpired extends BaseNotification
{
    public function __construct(public JobOffer $jobOffer) {}

    protected function event(): string
    {
        return 'job_expiring';
    }

    protected function title(): string
    {
        return 'Votre offre a expiré';
    }

    protected function body(): string
    {
        return "L'offre « {$this->jobOffer->title} » a atteint sa date de clôture et n'est plus visible. Les candidatures reçues restent consultables ; vous pouvez la republier si votre formule le permet.";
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
