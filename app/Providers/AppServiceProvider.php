<?php

namespace App\Providers;

use App\Models\Application;
use App\Models\Company;
use App\Models\CompanyDocument;
use App\Models\JobOffer;
use App\Models\Invoice;
use App\Models\Interview;
use App\Models\Plan;
use App\Models\Report;
use App\Models\Resume;
use App\Models\Setting;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Protège contre l'assignation de masse d'attributs inconnus et les requêtes N+1 en développement
        Model::preventLazyLoading(! $this->app->isProduction());
        Model::preventSilentlyDiscardingAttributes(! $this->app->isProduction());

        // Noms stables stockés en base pour les relations polymorphes (signalements, audit)
        Relation::enforceMorphMap([
            'user' => User::class,
            'company' => Company::class,
            'company_document' => CompanyDocument::class,
            'job_offer' => JobOffer::class,
            'application' => Application::class,
            'resume' => Resume::class,
            'report' => Report::class,
            'plan' => Plan::class,
            'subscription' => Subscription::class,
            'invoice' => Invoice::class,
            'interview' => Interview::class,
            'setting' => Setting::class,
        ]);

        if ($this->app->isProduction()) {
            URL::forceScheme('https');

            // Garde-fou : le mode debug expose le code, la configuration et les requêtes SQL dans les erreurs
            if (config('app.debug')) {
                config(['app.debug' => false]);
                Log::critical('APP_DEBUG=true en production : forcé à false. Corrigez le fichier .env.');
            }
        }

        $this->configureRateLimiting();
        $this->configureAuthLinks();
    }

    private function configureRateLimiting(): void
    {
        // Limite globale. Les appels du serveur Next lui-même (rendu des pages publiques : machine locale, sans IP
        // de visiteur transmise) regroupent tous les visiteurs : ils ont leur propre quota, plus large.
        RateLimiter::for('api', function (Request $request) {
            if ($request->user()) {
                return Limit::perMinute(120)->by('user:'.$request->user()->id);
            }

            $internal = in_array($request->server('REMOTE_ADDR'), ['127.0.0.1', '::1'], true)
                && ! $request->headers->has('X-Forwarded-For');

            return $internal
                ? Limit::perMinute((int) config('zaoki.internal_rate_per_minute'))->by('internal-frontend')
                : Limit::perMinute(120)->by('ip:'.$request->ip());
        });

        // Authentification : limite par IP et par adresse e-mail (le verrouillage du compte est géré par LoginGuard)
        RateLimiter::for('auth', fn (Request $request) => [
            Limit::perMinute(10)->by($request->ip()),
            Limit::perMinute(10)->by(strtolower((string) $request->input('email')).'|'.$request->ip()),
        ]);

        RateLimiter::for('applications', fn (Request $request) => Limit::perHour(30)->by($request->user()?->id ?: $request->ip()));
        RateLimiter::for('uploads', fn (Request $request) => Limit::perHour(20)->by($request->user()?->id ?: $request->ip()));
    }

    /** Les liens des e-mails pointent vers le frontend, qui appelle ensuite l'API. */
    private function configureAuthLinks(): void
    {
        ResetPassword::createUrlUsing(fn (User $user, string $token) => config('app.frontend_url')
            .'/reinitialiser-mot-de-passe?token='.$token.'&email='.urlencode($user->email));

        VerifyEmail::createUrlUsing(function (User $user) {
            $apiUrl = URL::temporarySignedRoute('api.v1.verification.verify', now()->addHours(24), [
                'id' => $user->getKey(),
                'hash' => sha1($user->getEmailForVerification()),
            ]);

            return config('app.frontend_url').'/verifier-email?url='.urlencode($apiUrl);
        });
    }
}
