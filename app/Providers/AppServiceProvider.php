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
        }

        $this->configureRateLimiting();
        $this->configureAuthLinks();
    }

    private function configureRateLimiting(): void
    {
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)->by($request->user()?->id ?: $request->ip()));

        // Authentification : limite par IP et par adresse e-mail
        RateLimiter::for('auth', fn (Request $request) => [
            Limit::perMinute(10)->by($request->ip()),
            Limit::perMinute(5)->by(strtolower((string) $request->input('email')).'|'.$request->ip()),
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
