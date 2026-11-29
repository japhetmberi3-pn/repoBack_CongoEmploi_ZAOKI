<?php

namespace App\Notifications;

use App\Enums\InterviewStatus;
use App\Models\Interview;

/** Pour le candidat : entretien reporté (nouvelle date) ou annulé par le recruteur. */
class InterviewUpdated extends BaseNotification
{
    public function __construct(public Interview $interview) {}

    protected function event(): string
    {
        return 'interview_scheduled';
    }

    private function cancelled(): bool
    {
        return $this->interview->status === InterviewStatus::Cancelled;
    }

    protected function title(): string
    {
        return $this->cancelled() ? 'Entretien annulé' : 'Entretien reporté';
    }

    protected function body(): string
    {
        $job = $this->interview->application->jobOffer->title;

        if ($this->cancelled()) {
            $reason = $this->interview->cancellation_reason ? " Motif : {$this->interview->cancellation_reason}" : '';

            return "L'entretien prévu pour l'offre « $job » a été annulé par le recruteur.$reason";
        }

        $date = $this->interview->scheduled_at->timezone('Africa/Brazzaville')->format('d/m/Y à H:i');

        return "L'entretien pour l'offre « $job » est reporté au $date. Merci de confirmer ce nouveau créneau.";
    }

    protected function actionUrl(): ?string
    {
        return $this->frontend("candidat/candidatures/{$this->interview->application_id}");
    }

    protected function payload(): array
    {
        return ['interview_id' => $this->interview->id, 'application_id' => $this->interview->application_id, 'status' => $this->interview->status->value];
    }
}
