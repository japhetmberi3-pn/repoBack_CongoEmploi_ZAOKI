<?php

namespace App\Services;

use App\Enums\CompanyDocumentStatus;
use App\Enums\InterviewStatus;
use App\Enums\JobOfferStatus;
use App\Models\CandidateProfile;
use App\Models\CompanyDocument;
use App\Models\Interview;
use App\Models\JobOffer;
use App\Models\User;
use App\Notifications\CompanyDocumentToRenew;
use App\Notifications\IncompleteProfileReminder;
use App\Notifications\InterviewReminder;
use App\Notifications\InterviewUnanswered;
use App\Notifications\InterviewUpcoming;
use App\Notifications\JobOfferExpiringSoon;
use App\Notifications\StaleDraftReminder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Relances et nettoyages automatiques, appelés par les tâches planifiées.
 * Chaque relance est horodatée pour n'être envoyée qu'une seule fois.
 * Les horodatages sont écrits sans toucher à updated_at (qui sert à mesurer l'inactivité).
 */
class AutomationService
{
    private function cfg(string $key): mixed
    {
        return config("zaoki.automation.$key");
    }

    /** Offres publiées qui expirent bientôt → prévenir le recruteur. */
    public function remindExpiringJobOffers(): int
    {
        $count = 0;

        JobOffer::where('status', JobOfferStatus::Published->value)
            ->whereNull('expiry_reminded_at')
            ->whereBetween('expires_at', [now(), now()->addDays($this->cfg('job_expiry_warning_days'))])
            ->with(['author', 'company'])
            ->chunkById(100, function ($jobs) use (&$count) {
                foreach ($jobs as $job) {
                    $recipients = $job->author ? collect([$job->author]) : $job->company->activeMembers()->get();
                    Notification::send($recipients, new JobOfferExpiringSoon($job));
                    $this->stamp('job_offers', $job->id, 'expiry_reminded_at');
                    $count++;
                }
            });

        return $count;
    }

    /** Brouillons inactifs → relance unique, avec la date de suppression prévue. */
    public function remindStaleDrafts(): int
    {
        $count = 0;
        $purgeIn = $this->cfg('draft_purge_days') - $this->cfg('draft_reminder_days');

        JobOffer::where('status', JobOfferStatus::Draft->value)
            ->whereNull('draft_reminded_at')
            ->where('updated_at', '<=', now()->subDays($this->cfg('draft_reminder_days')))
            ->whereNotNull('author_id')
            ->with('author')
            ->chunkById(100, function ($jobs) use (&$count, $purgeIn) {
                foreach ($jobs as $job) {
                    $job->author?->notify(new StaleDraftReminder($job, $purgeIn));
                    $this->stamp('job_offers', $job->id, 'draft_reminded_at');
                    $count++;
                }
            });

        return $count;
    }

    /** Brouillons abandonnés (sans candidature) → suppression logique. */
    public function purgeAbandonedDrafts(): int
    {
        $count = 0;

        JobOffer::where('status', JobOfferStatus::Draft->value)
            ->where('updated_at', '<=', now()->subDays($this->cfg('draft_purge_days')))
            ->whereDoesntHave('applications')
            ->chunkById(100, function ($jobs) use (&$count) {
                foreach ($jobs as $job) {
                    $job->delete();
                    AuditLogger::log('job_offer.draft_purged', $job, [], [], 'Brouillon inactif supprimé automatiquement');
                    $count++;
                }
            });

        return $count;
    }

    /** Invitations à un entretien sans réponse depuis N heures → relance unique du candidat. */
    public function remindUnansweredInterviews(): int
    {
        $count = 0;

        Interview::where('status', InterviewStatus::Proposed->value)
            ->whereNull('reminded_at')
            ->where('updated_at', '<=', now()->subHours($this->cfg('interview_reminder_hours')))
            ->where('scheduled_at', '>', now())
            ->with('application.candidateProfile.user')
            ->chunkById(100, function ($interviews) use (&$count) {
                foreach ($interviews as $interview) {
                    $interview->application->candidateProfile->user->notify(new InterviewReminder($interview));
                    $this->stamp('interviews', $interview->id, 'reminded_at');
                    $count++;
                }
            });

        return $count;
    }

    /** Invitations dont la date est passée sans réponse → annulées, recruteurs prévenus. */
    public function cancelPastUnansweredInterviews(): int
    {
        if (! $this->cfg('interview_no_response_cancel')) {
            return 0;
        }

        $count = 0;

        Interview::where('status', InterviewStatus::Proposed->value)
            ->where('scheduled_at', '<=', now())
            ->with('application.jobOffer.company')
            ->chunkById(100, function ($interviews) use (&$count) {
                foreach ($interviews as $interview) {
                    $interview->status = InterviewStatus::Cancelled;
                    $interview->save();

                    $members = $interview->application->jobOffer->company->activeMembers()->get();
                    Notification::send($members, new InterviewUnanswered($interview));
                    $count++;
                }
            });

        return $count;
    }

    /** Justificatifs dont la date de validité est dépassée → « à renouveler ». */
    public function flagExpiredCompanyDocuments(): int
    {
        $count = 0;

        CompanyDocument::whereIn('status', [CompanyDocumentStatus::Approved->value, CompanyDocumentStatus::Pending->value])
            ->whereNotNull('expires_at')
            ->whereDate('expires_at', '<', today())
            ->with('company')
            ->chunkById(100, function ($documents) use (&$count) {
                foreach ($documents as $document) {
                    $old = $document->status;

                    DB::transaction(function () use ($document) {
                        $document->status = CompanyDocumentStatus::ToRenew;
                        $document->decision_reason = 'Date de validité dépassée';
                        $document->save();
                    });

                    AuditLogger::log('company_document.expired', $document, ['status' => $old->value], ['status' => 'to_renew'], 'Date de validité dépassée');
                    Notification::send($document->company->activeMembers()->get(), new CompanyDocumentToRenew($document));
                    $count++;
                }
            });

        return $count;
    }

    /** Candidats inscrits depuis N jours sans aucun CV → relance unique. */
    public function remindIncompleteProfiles(): int
    {
        $count = 0;

        CandidateProfile::whereNull('completion_reminded_at')
            ->where('created_at', '<=', now()->subDays($this->cfg('profile_reminder_days')))
            ->whereDoesntHave('resumes')
            ->whereHas('user', fn ($q) => $q->where('status', 'active'))
            ->with('user')
            ->chunkById(100, function ($profiles) use (&$count) {
                foreach ($profiles as $profile) {
                    $profile->user->notify(new IncompleteProfileReminder);
                    $this->stamp('candidate_profiles', $profile->id, 'completion_reminded_at');
                    $count++;
                }
            });

        return $count;
    }

    /** Entretiens confirmés dans les N prochaines heures → rappel unique au candidat et aux recruteurs. */
    public function remindUpcomingInterviews(): int
    {
        $count = 0;

        Interview::where('status', InterviewStatus::Confirmed->value)
            ->whereNull('upcoming_reminded_at')
            ->whereBetween('scheduled_at', [now(), now()->addHours($this->cfg('interview_upcoming_hours'))])
            ->with(['application.candidateProfile.user', 'application.jobOffer.company'])
            ->chunkById(100, function ($interviews) use (&$count) {
                foreach ($interviews as $interview) {
                    $interview->application->candidateProfile->user?->notify(new InterviewUpcoming($interview, forCandidate: true));
                    Notification::send(
                        $interview->application->jobOffer->company->activeMembers()->get(),
                        new InterviewUpcoming($interview, forCandidate: false),
                    );
                    $this->stamp('interviews', $interview->id, 'upcoming_reminded_at');
                    $count++;
                }
            });

        return $count;
    }

    /** Abonnements qui arrivent à échéance sans renouvellement prévu → relance unique. */
    public function remindExpiringSubscriptions(): int
    {
        return app(SubscriptionService::class)->remindExpiring($this->cfg('subscription_expiry_warning_days'));
    }

    /** Comptes supprimés depuis plus que la durée de conservation → anonymisés. */
    public function anonymizeDeletedAccounts(): int
    {
        $days = (int) config('zaoki.privacy.anonymize_after_days');
        $exporter = app(AccountDataExporter::class);
        $count = 0;

        User::onlyTrashed()
            ->whereNull('anonymized_at')
            ->where('deleted_at', '<=', now()->subDays($days))
            ->chunkById(100, function ($users) use (&$count, $exporter) {
                foreach ($users as $user) {
                    $exporter->anonymize($user);
                    $count++;
                }
            });

        return $count;
    }

    private function stamp(string $table, int $id, string $column): void
    {
        DB::table($table)->where('id', $id)->update([$column => now()]);
    }
}
