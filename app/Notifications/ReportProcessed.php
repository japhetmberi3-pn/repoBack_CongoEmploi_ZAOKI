<?php

namespace App\Notifications;

use App\Enums\ReportStatus;
use App\Models\Report;

/** Retour à l'auteur d'un signalement : sans détail de la sanction ni donnée sur la personne signalée. */
class ReportProcessed extends BaseNotification
{
    public function __construct(public Report $report) {}

    protected function event(): string
    {
        return 'report_processed';
    }

    protected function title(): string
    {
        return 'Votre signalement a été traité';
    }

    protected function body(): string
    {
        return $this->report->status === ReportStatus::Resolved
            ? "Merci : après examen, l'équipe de modération a pris les mesures nécessaires."
            : "Merci : après examen, l'équipe de modération n'a pas relevé de manquement aux règles de la plateforme.";
    }

    protected function payload(): array
    {
        return ['report_id' => $this->report->id, 'status' => $this->report->status->value];
    }
}
