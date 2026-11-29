<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\Enums\CompanyVerificationStatus;
use App\Enums\JobOfferStatus;
use App\Enums\ReportStatus;
use App\Models\Company;
use App\Models\JobOffer;
use App\Models\Report;
use App\Models\ReportAction;
use App\Models\User;
use App\Notifications\ReportProcessed;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Signalements et traitement des offres frauduleuses ou trompeuses (§ 3.1).
 *
 * 1. Un utilisateur connecté signale une offre, une entreprise ou un utilisateur (un signalement ouvert par élément).
 * 2. À partir de N auteurs distincts, une offre publiée est suspendue à titre conservatoire.
 * 3. Le modérateur décide : résolu (avec sanction éventuelle) ou rejeté, motif obligatoire.
 * 4. L'auteur est informé de l'issue, sans détail sur la sanction.
 */
class ReportService
{
    public const SANCTIONS = ['none', 'suspend_job_offer', 'close_job_offer', 'suspend_company', 'suspend_user'];

    public function __construct(private JobOfferService $jobs, private CompanyService $companies) {}

    public function create(User $reporter, Model $reportable, string $category, string $description): Report
    {
        $alreadyOpen = Report::where('reporter_id', $reporter->id)
            ->where('reportable_type', $reportable->getMorphClass())
            ->where('reportable_id', $reportable->getKey())
            ->whereIn('status', [ReportStatus::New->value, ReportStatus::InProgress->value])
            ->exists();

        if ($alreadyOpen) {
            throw ValidationException::withMessages(['reportable_id' => 'Vous avez déjà signalé cet élément ; il est en cours d’examen.']);
        }

        if ($reportable instanceof User && $reportable->is($reporter)) {
            throw ValidationException::withMessages(['reportable_id' => 'Vous ne pouvez pas vous signaler vous-même.']);
        }

        $report = DB::transaction(function () use ($reporter, $reportable, $category, $description) {
            $report = new Report([
                'reportable_type' => $reportable->getMorphClass(),
                'reportable_id' => $reportable->getKey(),
                'category' => $category,
                'description' => $description,
            ]);
            $report->reporter_id = $reporter->id;
            $report->status = ReportStatus::New;
            $report->save();

            $this->action($report, $reporter->id, 'created', null, ReportStatus::New);

            return $report;
        });

        if ($reportable instanceof JobOffer) {
            $this->autoSuspendIfNeeded($reportable);
        }

        return $report;
    }

    /** Décision du modérateur, avec sanction éventuelle appliquée sur l'élément signalé. */
    public function decide(Report $report, User $moderator, ReportStatus $status, ?string $note, string $sanction = 'none', bool $assignToMe = false): Report
    {
        DB::transaction(function () use ($report, $moderator, $status, $note, $sanction, $assignToMe) {
            $from = $report->status;
            $report->status = $status;

            if ($assignToMe || $status === ReportStatus::InProgress) {
                $report->assigned_to ??= $moderator->id;
            }

            $closing = in_array($status, [ReportStatus::Resolved, ReportStatus::Rejected], true);

            if ($closing) {
                $report->resolved_by = $moderator->id;
                $report->resolved_at = now();
                $report->resolution = $note;
            }

            $report->save();
            $this->action($report, $moderator->id, 'status_changed', $from, $status, $note);
            AuditLogger::log('report.status_changed', $report, ['status' => $from->value], ['status' => $status->value, 'sanction' => $sanction], $note);

            if ($status === ReportStatus::Resolved && $sanction !== 'none') {
                $this->applySanction($report, $moderator, $sanction, $note ?? 'Signalement fondé');
                $this->action($report, $moderator->id, "sanction:$sanction", null, null, $note);
            }

            // Un signalement rejeté lève la suspension conservatoire si plus aucun signalement n'est ouvert
            if ($status === ReportStatus::Rejected && $report->reportable instanceof JobOffer) {
                $this->liftPrecautionarySuspension($report->reportable, $moderator);
            }

            if ($closing && $report->reporter_id) {
                DB::afterCommit(fn () => $report->reporter?->notify(new ReportProcessed($report)));
            }
        });

        return $report;
    }

    private function applySanction(Report $report, User $moderator, string $sanction, string $reason): void
    {
        $target = $report->reportable;

        match ($sanction) {
            'suspend_job_offer', 'close_job_offer' => $this->sanctionJobOffer($target, $moderator, $sanction, $reason),
            'suspend_company' => $this->suspendCompany($target instanceof JobOffer ? $target->company : $target, $moderator, $reason),
            'suspend_user' => $this->suspendUser($target, $moderator, $reason),
        };
    }

    private function sanctionJobOffer(mixed $job, User $moderator, string $sanction, string $reason): void
    {
        if (! $job instanceof JobOffer) {
            throw ValidationException::withMessages(['sanction' => 'Cette sanction ne s’applique qu’à une offre.']);
        }

        $target = $sanction === 'close_job_offer' ? JobOfferStatus::Closed : JobOfferStatus::Suspended;

        if ($job->status !== $target && $job->status->canTransitionTo($target)) {
            $this->jobs->moderate($job->load('company'), $target, $moderator, $reason);
        }
    }

    /** Entreprise frauduleuse : suspendue et toutes ses offres en ligne retirées. */
    private function suspendCompany(mixed $company, User $moderator, string $reason): void
    {
        if (! $company instanceof Company) {
            throw ValidationException::withMessages(['sanction' => 'Cette sanction ne s’applique qu’à une entreprise ou à une offre.']);
        }

        $this->companies->changeVerificationStatus($company, CompanyVerificationStatus::Suspended, $moderator, $reason);

        $company->jobOffers()->whereIn('status', [JobOfferStatus::Published->value, JobOfferStatus::Pending->value])
            ->with(['company', 'author'])->get()
            ->each(function (JobOffer $job) use ($moderator, $reason) {
                $target = $job->status === JobOfferStatus::Pending ? JobOfferStatus::Rejected : JobOfferStatus::Suspended;
                $this->jobs->moderate($job, $target, $moderator, $reason);
            });
    }

    private function suspendUser(mixed $user, User $moderator, string $reason): void
    {
        if (! $user instanceof User) {
            throw ValidationException::withMessages(['sanction' => 'Cette sanction ne s’applique qu’à un utilisateur.']);
        }

        if (! $moderator->hasPermission('users.manage')) {
            abort(403, 'La suspension d’un compte requiert la permission users.manage.');
        }

        $old = $user->status;
        $user->forceFill(['status' => AccountStatus::Suspended, 'status_reason' => $reason])->save();
        $user->tokens()->delete();
        AuditLogger::log('user.status_changed', $user, ['status' => $old->value], ['status' => 'suspended'], $reason);
    }

    /** Seuil atteint : offre publiée suspendue en attendant l'examen d'un modérateur. */
    private function autoSuspendIfNeeded(JobOffer $job): void
    {
        $threshold = (int) config('zaoki.moderation.auto_suspend_reports');

        if ($threshold < 1 || $job->status !== JobOfferStatus::Published) {
            return;
        }

        $reporters = Report::where('reportable_type', $job->getMorphClass())
            ->where('reportable_id', $job->id)
            ->whereIn('status', [ReportStatus::New->value, ReportStatus::InProgress->value])
            ->distinct()
            ->count('reporter_id');

        if ($reporters >= $threshold) {
            $this->jobs->transition($job, JobOfferStatus::Suspended, null, "Suspension conservatoire : $reporters signalements en attente d'examen");
            AuditLogger::log('job_offer.auto_suspended', $job, ['status' => 'published'], ['status' => 'suspended'], "$reporters signalements");
        }
    }

    private function liftPrecautionarySuspension(JobOffer $job, User $moderator): void
    {
        $stillOpen = Report::where('reportable_type', $job->getMorphClass())
            ->where('reportable_id', $job->id)
            ->whereIn('status', [ReportStatus::New->value, ReportStatus::InProgress->value])
            ->exists();

        $lastReason = (string) $job->statusHistories()->reorder()->latest('id')->value('reason');
        $wasAuto = str_starts_with($lastReason, 'Suspension conservatoire');

        if (! $stillOpen && $wasAuto && $job->status === JobOfferStatus::Suspended
            && ($job->expires_at === null || $job->expires_at->isFuture())) {
            $this->jobs->transition($job, JobOfferStatus::Published, $moderator, 'Signalements non fondés : offre rétablie');
        }
    }

    private function action(Report $report, ?int $actorId, string $action, ?ReportStatus $from, ?ReportStatus $to, ?string $note = null): void
    {
        ReportAction::create([
            'report_id' => $report->id,
            'actor_id' => $actorId,
            'action' => $action,
            'from_status' => $from?->value,
            'to_status' => $to?->value,
            'note' => $note,
        ]);
    }
}
