<?php

namespace App\Services;

use App\Enums\ApplicationStatus;
use App\Models\Application;
use App\Models\ApplicationStatusHistory;
use App\Models\CandidateProfile;
use App\Models\JobOffer;
use App\Models\Resume;
use App\Models\User;
use App\Notifications\ApplicationReceived;
use App\Notifications\ApplicationStatusChanged;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

class ApplicationService
{
    public function __construct(private PrivateFileService $files) {}

    public function apply(CandidateProfile $candidate, JobOffer $job, ?Resume $resume, ?string $message): Application
    {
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

        try {
            $application = DB::transaction(function () use ($candidate, $job, $resume, $message) {
                // Verrou sur l'offre pour sérialiser les candidatures concurrentes
                JobOffer::whereKey($job->id)->lockForUpdate()->first();

                if (Application::where('job_offer_id', $job->id)->where('candidate_profile_id', $candidate->id)->exists()) {
                    throw ValidationException::withMessages(['job_offer_id' => 'Vous avez déjà postulé à cette offre.']);
                }

                $application = new Application([
                    'job_offer_id' => $job->id,
                    'candidate_profile_id' => $candidate->id,
                    'resume_id' => $resume->id,
                    'cover_message' => $message,
                ]);
                $application->status = ApplicationStatus::Received;
                $application->status_changed_at = now();
                // Copie figée du CV envoyé : le candidat peut remplacer son CV ensuite
                $application->resume_snapshot_path = $this->files->copy(
                    $resume->disk,
                    $resume->path,
                    'applications/'.$job->id.'/'.basename($resume->path),
                );
                $application->save();

                $this->recordHistory($application, null, ApplicationStatus::Received, $candidate->user);

                return $application;
            });
        } catch (UniqueConstraintViolationException) {
            // Filet de sécurité : la contrainte d'unicité en base a bloqué un doublon concurrent
            throw ValidationException::withMessages(['job_offer_id' => 'Vous avez déjà postulé à cette offre.']);
        }

        $recipients = $job->company->activeMembers()->get();
        Notification::send($recipients, new ApplicationReceived($application));

        return $application;
    }

    public function changeStatus(Application $application, ApplicationStatus $target, User $actor, ?string $note = null, bool $visibleToCandidate = true): Application
    {
        $from = $application->status;

        if (! $from->canTransitionTo($target)) {
            throw ValidationException::withMessages([
                'status' => "Transition impossible : « {$from->label()} » → « {$target->label()} ».",
            ]);
        }

        DB::transaction(function () use ($application, $from, $target, $actor, $note, $visibleToCandidate) {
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

        if ($visibleToCandidate) {
            $application->candidateProfile->user->notify(new ApplicationStatusChanged($application));
        }

        return $application;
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

            $this->recordHistory($application, $from, ApplicationStatus::Withdrawn, $candidate, $reason);
        });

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
