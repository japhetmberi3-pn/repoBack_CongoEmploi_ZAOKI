<?php

namespace App\Console\Commands;

use App\Services\AutomationService;
use Illuminate\Console\Command;

/**
 * Lance une relance ou un nettoyage automatique.
 * Exemple : php artisan zaoki:automation interviews:remind
 */
class RunAutomation extends Command
{
    protected $signature = 'zaoki:automation {task : jobs:remind-expiring | jobs:remind-drafts | jobs:purge-drafts | interviews:remind | interviews:cancel-unanswered | documents:flag-expired | profiles:remind-incomplete | interviews:remind-upcoming | subscriptions:remind-expiring | accounts:anonymize}';

    protected $description = 'Relances et nettoyages automatiques de ZAOKI';

    public const TASKS = [
        'jobs:remind-expiring' => ['remindExpiringJobOffers', 'offre(s) bientôt expirée(s) signalée(s)'],
        'jobs:remind-drafts' => ['remindStaleDrafts', 'brouillon(s) inactif(s) relancé(s)'],
        'jobs:purge-drafts' => ['purgeAbandonedDrafts', 'brouillon(s) abandonné(s) supprimé(s)'],
        'interviews:remind' => ['remindUnansweredInterviews', 'invitation(s) sans réponse relancée(s)'],
        'interviews:cancel-unanswered' => ['cancelPastUnansweredInterviews', 'entretien(s) sans réponse annulé(s)'],
        'documents:flag-expired' => ['flagExpiredCompanyDocuments', 'justificatif(s) passé(s) à renouveler'],
        'profiles:remind-incomplete' => ['remindIncompleteProfiles', 'candidat(s) sans CV relancé(s)'],
        'interviews:remind-upcoming' => ['remindUpcomingInterviews', 'rappel(s) d’entretien envoyé(s)'],
        'subscriptions:remind-expiring' => ['remindExpiringSubscriptions', 'abonnement(s) bientôt échu(s) signalé(s)'],
        'accounts:anonymize' => ['anonymizeDeletedAccounts', 'compte(s) supprimé(s) anonymisé(s)'],
    ];

    public function handle(AutomationService $service): int
    {
        $task = $this->argument('task');

        if (! isset(self::TASKS[$task])) {
            $this->error("Tâche inconnue : $task");

            return self::INVALID;
        }

        [$method, $label] = self::TASKS[$task];
        $count = $service->{$method}();
        $this->info(now()->toDateTimeString()." — $count $label.");

        return self::SUCCESS;
    }
}
