<?php

namespace App\Services;

use App\Enums\JobOfferStatus;
use App\Models\Company;
use App\Models\JobOffer;
use App\Models\JobOfferStatusHistory;
use App\Models\Skill;
use App\Models\User;
use App\Notifications\JobOfferExpired;
use App\Notifications\JobOfferModerated;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class JobOfferService
{
    public function create(User $author, Company $company, array $data): JobOffer
    {
        return DB::transaction(function () use ($author, $company, $data) {
            $job = new JobOffer(Arr::except($data, ['skills']));
            $job->company()->associate($company);
            $job->author()->associate($author);
            $job->status = JobOfferStatus::Draft;
            $job->save();

            $this->syncSkills($job, $data['skills'] ?? []);
            $this->recordHistory($job, null, JobOfferStatus::Draft, $author);

            return $job;
        });
    }

    public function update(JobOffer $job, array $data): JobOffer
    {
        if (! $job->status->isEditable()) {
            throw ValidationException::withMessages([
                'status' => "Une offre au statut « {$job->status->label()} » ne peut pas être modifiée.",
            ]);
        }

        return DB::transaction(function () use ($job, $data) {
            $job->fill(Arr::except($data, ['skills']))->save();
            Cache::forget(JobOffer::fullCacheKey($job->id)); // le nombre de places a pu changer

            if (array_key_exists('skills', $data)) {
                $this->syncSkills($job, $data['skills'] ?? []);
            }

            return $job;
        });
    }

    /** Soumission à la modération par le recruteur. */
    public function submit(JobOffer $job, User $actor): JobOffer
    {
        $company = $job->company;

        if (! $company->canPublish()) {
            throw ValidationException::withMessages([
                'company' => "L'entreprise doit être vérifiée avant de soumettre une offre à publication. Le brouillon reste enregistré.",
            ]);
        }

        if ($job->expires_at !== null && $job->expires_at->isPast()) {
            throw ValidationException::withMessages(['expires_at' => 'La date de clôture doit être dans le futur.']);
        }

        // Verrou sur l'entreprise : deux soumissions simultanées ne peuvent pas prendre la même dernière place du quota
        return DB::transaction(function () use ($company, $job, $actor) {
            Company::whereKey($company->id)->lockForUpdate()->first();
            $this->ensureQuotaAvailable($company, $job);

            $job->submitted_at = now();

            return $this->transition($job, JobOfferStatus::Pending, $actor);
        });
    }

    /** Décision de modération (publier, rejeter, suspendre…). */
    public function moderate(JobOffer $job, JobOfferStatus $target, User $moderator, ?string $reason): JobOffer
    {
        if ($target === JobOfferStatus::Published) {
            if (! $job->company->canPublish()) {
                throw ValidationException::withMessages([
                    'company' => "L'entreprise n'est pas vérifiée et ne bénéficie d'aucune dérogation.",
                ]);
            }

            $job->published_at ??= now();
            $duration = $job->company->currentPlan()?->job_duration_days ?? 30;
            $job->expires_at ??= now()->addDays($duration);
        }

        $job->moderated_by = $moderator->id;
        $job->moderated_at = now();
        $job->moderation_reason = $reason;

        $old = $job->status;
        $job = $this->transition($job, $target, $moderator, $reason);

        AuditLogger::log('job_offer.moderated', $job, ['status' => $old->value], ['status' => $target->value], $reason);

        if ($job->author) {
            $job->author->notify(new JobOfferModerated($job, $reason));
        }

        return $job;
    }

    public function close(JobOffer $job, User $actor, ?string $reason = null): JobOffer
    {
        $job->closed_at = now();

        return $this->transition($job, JobOfferStatus::Closed, $actor, $reason);
    }

    /** Transition contrôlée par le workflow + historisation. */
    public function transition(JobOffer $job, JobOfferStatus $target, ?User $actor, ?string $reason = null): JobOffer
    {
        $from = $job->status;

        if (! $from->canTransitionTo($target)) {
            throw ValidationException::withMessages([
                'status' => "Transition impossible : « {$from->label()} » → « {$target->label()} ».",
            ]);
        }

        return DB::transaction(function () use ($job, $from, $target, $actor, $reason) {
            $job->status = $target;
            $job->save();
            $this->recordHistory($job, $from, $target, $actor, $reason);

            if ($target === JobOfferStatus::Published) {
                Cache::forget(JobOffer::fullCacheKey($job->id));
            }

            return $job;
        });
    }

    /** Tâche planifiée : passe en « expirée » les offres dont la date est dépassée. */
    public function expireOutdated(): int
    {
        $count = 0;

        JobOffer::where('status', JobOfferStatus::Published->value)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->with('author')
            ->chunkById(200, function ($jobs) use (&$count) {
                foreach ($jobs as $job) {
                    $this->transition($job, JobOfferStatus::Expired, null, 'Expiration automatique');
                    $job->author?->notify(new JobOfferExpired($job));
                    $count++;
                }
            });

        return $count;
    }

    /**
     * Restrictions de quota (§ 3.3) : sans formule active, aucune soumission ; sinon limite d'offres
     * simultanément actives et, pour la publication ponctuelle, nombre d'offres sur la période payée.
     * Le brouillon reste toujours enregistré.
     */
    private function ensureQuotaAvailable(Company $company, JobOffer $job): void
    {
        $plan = $company->currentPlan();

        if ($plan === null) {
            throw ValidationException::withMessages([
                'quota' => 'Aucune formule active : choisissez une publication ponctuelle ou un abonnement pour soumettre cette offre. Le brouillon reste enregistré.',
            ]);
        }

        $max = $plan->max_active_jobs;

        if ($max !== null) {
            $active = $company->jobOffers()
                ->whereIn('status', [JobOfferStatus::Pending->value, JobOfferStatus::Published->value])
                ->whereKeyNot($job->id)
                ->count();

            if ($active >= $max) {
                throw ValidationException::withMessages([
                    'quota' => "Votre formule « {$plan->name} » autorise $max offre(s) active(s). Clôturez une offre ou changez de formule.",
                ]);
            }
        }

        $perPeriod = $plan->features['jobs_per_subscription'] ?? null;
        $subscription = $company->activeSubscription;

        if ($perPeriod !== null && $subscription
            && app(SubscriptionService::class)->jobsSubmittedDuring($company, $subscription, $job->id) >= $perPeriod) {
            throw ValidationException::withMessages([
                'quota' => "Votre formule « {$plan->name} » couvre $perPeriod offre(s). Souscrivez une nouvelle formule pour publier une autre offre.",
            ]);
        }
    }

    private function syncSkills(JobOffer $job, array $skills): void
    {
        $sync = [];

        foreach ($skills as $skill) {
            $name = is_array($skill) ? $skill['name'] : $skill;
            $sync[Skill::findOrCreateByName($name)->id] = ['is_required' => is_array($skill) ? ($skill['is_required'] ?? true) : true];
        }

        $job->skills()->sync($sync);
    }

    private function recordHistory(JobOffer $job, ?JobOfferStatus $from, JobOfferStatus $to, ?User $actor, ?string $reason = null): void
    {
        JobOfferStatusHistory::create([
            'job_offer_id' => $job->id,
            'actor_id' => $actor?->id,
            'from_status' => $from?->value,
            'to_status' => $to->value,
            'reason' => $reason,
        ]);
    }
}
