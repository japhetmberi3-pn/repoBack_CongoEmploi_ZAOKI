<?php

namespace App\Notifications;

use App\Models\Application;

class ApplicationStatusChanged extends BaseNotification
{
    public function __construct(public Application $application) {}

    protected function event(): string
    {
        return 'application_status_changed';
    }

    protected function title(): string
    {
        return 'Votre candidature a évolué';
    }

    protected function body(): string
    {
        return "Votre candidature à l'offre « {$this->application->jobOffer->title} » est désormais : {$this->application->status->label()}.";
    }

    protected function actionUrl(): ?string
    {
        return $this->frontend("candidat/candidatures/{$this->application->id}");
    }

    protected function payload(): array
    {
        return ['application_id' => $this->application->id, 'status' => $this->application->status->value];
    }
}
