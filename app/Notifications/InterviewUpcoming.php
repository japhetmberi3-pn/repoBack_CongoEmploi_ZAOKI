<?php

namespace App\Notifications;

use App\Models\Interview;

/** Rappel avant un entretien confirmé (candidat et recruteurs). */
class InterviewUpcoming extends BaseNotification
{
    public function __construct(public Interview $interview, public bool $forCandidate = true) {}

    protected function event(): string
    {
        return 'interview_reminder';
    }

    protected function title(): string
    {
        return 'Rappel : entretien à venir';
    }

    protected function body(): string
    {
        $date = $this->interview->scheduled_at->timezone('Africa/Brazzaville')->format('d/m/Y à H:i');
        $job = $this->interview->application->jobOffer->title;
        $where = match ($this->interview->mode->value) {
            'in_person' => $this->interview->location ? " — lieu : {$this->interview->location}" : '',
            'phone' => ' — par téléphone',
            default => ' — en visioconférence',
        };

        return $this->forCandidate
            ? "Votre entretien pour l'offre « $job » a lieu le $date$where."
            : "Entretien prévu le $date$where pour l'offre « $job ».";
    }

    protected function actionUrl(): ?string
    {
        return $this->forCandidate
            ? $this->frontend("candidat/candidatures/{$this->interview->application_id}")
            : $this->frontend("recruteur/candidatures/{$this->interview->application_id}");
    }

    protected function payload(): array
    {
        return ['interview_id' => $this->interview->id, 'application_id' => $this->interview->application_id];
    }
}
