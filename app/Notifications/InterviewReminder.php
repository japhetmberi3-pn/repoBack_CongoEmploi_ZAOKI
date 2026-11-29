<?php

namespace App\Notifications;

use App\Models\Interview;

class InterviewReminder extends BaseNotification
{
    public function __construct(public Interview $interview) {}

    protected function event(): string
    {
        return 'interview_reminder';
    }

    protected function title(): string
    {
        return 'Une invitation à un entretien attend votre réponse';
    }

    protected function body(): string
    {
        $date = $this->interview->scheduled_at->timezone('Africa/Brazzaville')->format('d/m/Y à H:i');

        return "Merci de confirmer ou de demander un autre créneau pour l'entretien du $date.";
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
