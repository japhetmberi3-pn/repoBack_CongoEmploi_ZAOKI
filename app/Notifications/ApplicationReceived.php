<?php

namespace App\Notifications;

use App\Models\Application;

class ApplicationReceived extends BaseNotification
{
    public function __construct(public Application $application) {}

    protected function event(): string
    {
        return 'application_received';
    }

    protected function title(): string
    {
        return 'Nouvelle candidature reçue';
    }

    protected function body(): string
    {
        return "Une nouvelle candidature a été reçue pour l'offre « {$this->application->jobOffer->title} ».";
    }

    protected function actionUrl(): ?string
    {
        return $this->frontend("recruteur/offres/{$this->application->job_offer_id}/candidatures");
    }

    protected function payload(): array
    {
        return ['application_id' => $this->application->id, 'job_offer_id' => $this->application->job_offer_id];
    }
}
