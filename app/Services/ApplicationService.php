<?php

namespace App\Services;

use App\Enums\ApplicationStatus;
use App\Enums\JobOfferStatus;
use App\Models\Application;
use App\Models\ApplicationStatusHistory;
use App\Models\CandidateProfile;
use App\Models\JobOffer;
use App\Models\Resume;
use App\Models\User;
use App\Notifications\ApplicationReceived;
use App\Notifications\ApplicationStatusChanged;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class ApplicationService
{
    public function __construct(private PrivateFileService $files) {}

    /**
     * Candidature, sûre face aux accès simultanés (dernière place disputée par plusieurs candidats) :
     * 1. refus immédiat, sans requête en base, si l'offre est déjà marquée complète (cache) ;
     * 2. la copie du CV (lente : disque) est faite AVANT la transaction, pour ne jamais garder de verrou pendant une E/S ;
     * 3. la place est réservée par un seul UPDATE conditionnel (« compteur < maximum ») : MySQL sérialise
     *    les requêtes sur la ligne, une seule obtient la dernière place, les autres reçoivent 409 ;
     * 4. la contrainte d'unicité (offre, candidat) bloque les doubles clics ; toute erreur annule la réservation.
     */
    public function apply(CandidateProfile $candidate, JobOffer $job, ?Resume $resume, ?string $message): Application
    {
        if (Cache::has(JobOffer::fullCacheKey($job->id)) || $job->isFull()) {
            $this->rejectFull($job);
        }

        if (! $job->isOpenForApplications()) {
            throw ValidationException::withMessages([
                'job_offer_id' => "Cette offre n'accepte plus de candidatures (fermée, expirée ou non publiée).",
            ]);
        }

        $resume ??= $candidate->defaultResume;

        if (! $resume) {
            throw ValidationException::withMessages(['resume_id' => 'Veuillez déposer un CV avant de postuler.']);
        }

        if ($resume->candidate_profile_id !== $candidate->id) {
            throw ValidationException::withMessages(['resume_id' => 'CV invalide.']);
        }

        if (Application::where('job_offer_id', $job->id)->where('candidate_profile_id', $candidate->id)->exists()) {
            throw ValidationException::withMessages(['job_offer_id' => 'Vous avez déjà postulé à cette offre.']);
        }

        // Copie figée du CV envoyé (le candidat peut remplacer son CV ensuite), hors transaction
        $snapshot = $this->files->copy(
            $resume->disk,
            $resume->path,
            'applications/'.$job->id.'/'.Str::uuid().'.'.pathinfo($resume->path, PATHINFO_EXTENSION),
        );

        try {
            $application = DB::transaction(function () use ($candidate, $job, $resume, $message, $snapshot) {
                $reserved = DB::table('job_offers')
                    ->where('id', $job->id)
                    ->where('status', JobOfferStatus::Published->value)
                    ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                    ->where(fn ($q) => $q->whereNull('max_applications')->orWhereColumn('applications_count', '<', 'max_applications'))
                    ->whereNull('deleted_at')
                    ->increment('applications_count');

                if ($reserved === 0) {
                    $fresh = JobOffer::find($job->id);

                    if ($fresh?->isFull()) {
                        $this->rejectFull($fresh);
                    }

                    throw ValidationException::withMessages([
                        'job_offer_id' => "Cette offre n'accepte plus de candidatures (fermée, expirée ou non publiée).",
                    ]);
                }

                $application = new Application([
                    'job_offer_id' => $job->id,
                    'candidate_profile_id' => $candidate->id,
                    'resume_id' => $resume->id,
                    'cover_message' => $message,
                ]);
                $application->status = ApplicationStatus::Received;
                $application->status_changed_at = now();
                $application->resume_snapshot_path = $snapshot;
                $application->save();

                $this->recordHistory($application, null, ApplicationStatus::Received, $candidate->user);

                return $application;
            });
        } catch (UniqueConstraintViolationException) {
            // Double clic / requêtes simultanées du même candidat : la contrainte en base a bloqué le doublon
            $this->files->delete(PrivateFileService::DISK, $snapshot);
            throw ValidationException::withMessages(['job_offer_id' => 'Vous avez déjà postulé à cette offre.']);
        } catch (Throwable $e) {
            $this->files->delete(PrivateFileService::DISK, $snapshot);
            throw $e;
        }

        $job->refresh();

        if ($job->isFull()) {
            // Dernière place prise : les demandes suivantes sont refusées sans toucher à la base
            Cache::forever(JobOffer::fullCacheKey($job->id), true);
        }

        $recipients = $job->company->activeMembers()->get();
        Notification::send($recipients, new ApplicationReceived($application));

        return $application;
    }

    /** 409 Conflict : plus aucune place. Réponse légère et explicite pour le frontend. */
    private function rejectFull(JobOffer $job): never
    {
        Cache::forever(JobOffer::fullCacheKey($job->id), true);

        throw new HttpResponseException(response()->json([
            'message' => 'Il n’y a plus de place pour cette offre : le nombre maximum de candidatures est atteint.',
            'errors' => ['job_offer_id' => ['Il n’y a plus de place pour cette offre.']],
            'full' => true,
        ], 409));
    }

    public function changeStatus(Application $application, ApplicationStatus $target, User $actor, ?string $note = null, bool $visibleToCandidate = true): Application
    {
        $from = $application->status;

        if (! $from->canTransitionTo($target)) {
            throw ValidationException::withMessages([
                'status' => "Transition impossible : « {$from->label()} » → « {$target->label()} ».",
            ]);
        }

        $filled = false;

        DB::transaction(function () use ($application, $from, $target, $actor, $note, $visibleToCandidate, &$filled) {
            // Retenir un candidat : verrou sur l'offre d'abord (toujours le même ordre offre → candidature,
            // pour éviter les interblocages), puis contrôle du nombre de postes encore libres
            if ($target === ApplicationStatus::Accepted) {
                $job = JobOffer::whereKey($application->job_offer_id)->lockForUpdate()->first();
                $accepted = Application::where('job_offer_id', $job->id)->where('status', ApplicationStatus::Accepted->value)->count();

                if ($accepted >= $job->positions) {
                    throw new HttpResponseException(response()->json([
                        'message' => "Tous les postes de cette offre sont déjà pourvus ({$job->positions}).",
                        'errors' => ['status' => ['Tous les postes sont déjà pourvus.']],
                        'filled' => true,
                    ], 409));
                }

                $filled = $accepted + 1 >= $job->positions;
            }

            // Verrou pour éviter deux changements de statut concurrents incohérents
            $fresh = Application::whereKey($application->id)->lockForUpdate()->first();

            if ($fresh->status !== $from) {
                throw ValidationException::withMessages(['status' => 'La candidature a été modifiée entre-temps. Rechargez-la.']);
            }

            $application->status = $target;
            $application->status_changed_at = now();
            $application->save();

            $this->recordHistory($application, $from, $target, $actor, $note, $visibleToCandidate);
        });

        if ($filled) {
            $this->markFilled($application->job_offer_id, $actor);
        }

        if ($visibleToCandidate) {
            $application->candidateProfile->user->notify(new ApplicationStatusChanged($application));
        }

        return $application;
    }

    /** Tous les postes pourvus : l'offre est clôturée (plus aucune candidature). */
    private function markFilled(int $jobId, User $actor): void
    {
        $job = JobOffer::find($jobId);
        $job->forceFill(['filled_at' => now()])->save();
        Cache::forever(JobOffer::fullCacheKey($jobId), true);

        if ($job->status === JobOfferStatus::Published) {
            $job->closed_at = now();
            app(JobOfferService::class)->transition($job, JobOfferStatus::Closed, $actor, 'Poste(s) pourvu(s)');
        }
    }

    /** Retrait par le candidat, possible tant que l'état n'est pas final. */
    public function withdraw(Application $application, User $candidate, ?string $reason = null): Application
    {
        if ($application->status->isFinal()) {
            throw ValidationException::withMessages([
                'status' => 'Cette candidature ne peut plus être retirée.',
            ]);
        }

        $from = $application->status;

        DB::transaction(function () use ($application, $from, $candidate, $reason) {
            $application->status = ApplicationStatus::Withdrawn;
            $application->status_changed_at = now();
            $application->withdrawn_at = now();
            $application->save();

            // La place libérée redevient disponible
            DB::table('job_offers')->where('id', $application->job_offer_id)->where('applications_count', '>', 0)->decrement('applications_count');

            $this->recordHistory($application, $from, ApplicationStatus::Withdrawn, $candidate, $reason);
        });

        Cache::forget(JobOffer::fullCacheKey($application->job_offer_id));

        return $application;
    }

    private function recordHistory(Application $application, ?ApplicationStatus $from, ApplicationStatus $to, ?User $actor, ?string $note = null, bool $visible = true): void
    {
        ApplicationStatusHistory::create([
            'application_id' => $application->id,
            'actor_id' => $actor?->id,
            'from_status' => $from?->value,
            'to_status' => $to->value,
            'note' => $note,
            'visible_to_candidate' => $visible,
        ]);
    }
}
