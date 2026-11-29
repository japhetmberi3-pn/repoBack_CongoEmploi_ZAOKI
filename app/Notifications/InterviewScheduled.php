<?php

namespace App\Notifications;

use App\Models\Interview;

class InterviewScheduled extends BaseNotification
{
    public function __construct(public Interview $interview) {}

    protected function event(): string
    {
        return 'interview_scheduled';
    }

    protected function title(): string
    {
        return 'Invitation à un entretien';
    }

    protected function body(): string
    {
        $date = $this->interview->scheduled_at->timezone('Africa/Brazzaville')->format('d/m/Y à H:i');

        return "Vous êtes invité(e) à un entretien ({$this->interview->mode->label()}) le $date pour l'offre « {$this->interview->application->jobOffer->title} ».";
    }

    protected function actionUrl(): ?string
    {
        return $this->frontend("candidat/candidatures/{$this->interview->application_id}");
    }

    protected function payload(): array
    {
        return ['interview_id' => $this->interview->id, 'application_id' => $this->interview->application_id];
    }
}
