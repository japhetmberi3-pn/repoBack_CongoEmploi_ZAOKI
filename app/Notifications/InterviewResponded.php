<?php

namespace App\Notifications;

use App\Models\Interview;

class InterviewResponded extends BaseNotification
{
    public function __construct(public Interview $interview) {}

    protected function event(): string
    {
        return 'interview_responded';
    }

    protected function title(): string
    {
        return 'Réponse à une invitation à un entretien';
    }

    protected function body(): string
    {
        return "Le candidat a répondu à l'invitation : {$this->interview->status->label()}.";
    }

    protected function payload(): array
    {
        return ['interview_id' => $this->interview->id, 'application_id' => $this->interview->application_id];
    }
}
