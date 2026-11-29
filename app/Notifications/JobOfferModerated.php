<?php

namespace App\Notifications;

use App\Models\JobOffer;

class JobOfferModerated extends BaseNotification
{
    public function __construct(public JobOffer $jobOffer, public ?string $reason = null) {}

    protected function event(): string
    {
        return 'moderation_decision';
    }

    protected function title(): string
    {
        return 'Décision de modération sur votre offre';
    }

    protected function body(): string
    {
        $text = "Votre offre « {$this->jobOffer->title} » est désormais : {$this->jobOffer->status->label()}.";

        return $this->reason ? "$text Motif : {$this->reason}" : $text;
    }

    protected function actionUrl(): ?string
    {
        return $this->frontend("recruteur/offres/{$this->jobOffer->id}");
    }

    protected function payload(): array
    {
        return ['job_offer_id' => $this->jobOffer->id, 'status' => $this->jobOffer->status->value];
    }
}
