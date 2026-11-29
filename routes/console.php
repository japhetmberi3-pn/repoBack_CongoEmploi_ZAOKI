<?php

use App\Services\JobOfferService;
use App\Services\SubscriptionService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('jobs:expire', function (JobOfferService $service) {
    $count = $service->expireOutdated();
    $this->info("$count offre(s) expirée(s).");
})->purpose('Passe en « expirée » les offres publiées dont la date de clôture est dépassée');

Artisan::command('subscriptions:expire', function (SubscriptionService $service) {
    $count = $service->expireOutdated();
    $this->info("$count abonnement(s) expiré(s).");
})->purpose('Expire les abonnements arrivés à échéance et prévient les entreprises');

// Planification (cron : * * * * * php artisan schedule:run)
Schedule::command('jobs:expire')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('subscriptions:expire')->hourly()->withoutOverlapping();
// Relances et nettoyages automatiques (seuils dans config/zaoki.php → automation)
Schedule::command('zaoki:automation interviews:cancel-unanswered')->hourly()->withoutOverlapping();
Schedule::command('zaoki:automation interviews:remind')->hourly()->withoutOverlapping();
Schedule::command('zaoki:automation jobs:remind-expiring')->dailyAt('08:00')->timezone('Africa/Brazzaville');
Schedule::command('zaoki:automation jobs:remind-drafts')->dailyAt('09:00')->timezone('Africa/Brazzaville');
Schedule::command('zaoki:automation profiles:remind-incomplete')->dailyAt('10:00')->timezone('Africa/Brazzaville');
Schedule::command('zaoki:automation documents:flag-expired')->dailyAt('02:00')->timezone('Africa/Brazzaville');
Schedule::command('zaoki:automation jobs:purge-drafts')->dailyAt('03:00')->timezone('Africa/Brazzaville');
Schedule::command('zaoki:automation interviews:remind-upcoming')->everyThirtyMinutes()->withoutOverlapping();
Schedule::command('zaoki:automation subscriptions:remind-expiring')->dailyAt('08:30')->timezone('Africa/Brazzaville');
Schedule::command('zaoki:automation accounts:anonymize')->dailyAt('04:00')->timezone('Africa/Brazzaville');
Schedule::command('zaoki:backup')->dailyAt('01:30')->timezone('Africa/Brazzaville')->withoutOverlapping();

Schedule::command('sanctum:prune-expired --hours=48')->daily();
Schedule::command('auth:clear-resets')->daily();
