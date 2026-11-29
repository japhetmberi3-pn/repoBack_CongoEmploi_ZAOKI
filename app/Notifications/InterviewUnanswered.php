<?php

namespace App\Notifications;

use App\Models\Interview;

class InterviewUnanswered extends BaseNotification
{
    public function __construct(public Interview $interview) {}

    protected function event(): string
    {
        return 'interview_unanswered';
    }

    protected function title(): string
    {
        return 'Entretien annulé faute de réponse';
    }

    protected function body(): string
    {
        return "Le candidat n'a pas répondu à l'invitation avant la date prévue : l'entretien a été annulé automatiquement. Vous pouvez proposer un nouveau créneau.";
    }

    protected function actionUrl(): ?string
    {
        return $this->frontend("recruteur/offres/{$this->interview->application->job_offer_id}/candidatures");
    }

    protected function payload(): array
    {
        return ['interview_id' => $this->interview->id, 'application_id' => $this->interview->application_id];
    }
}
