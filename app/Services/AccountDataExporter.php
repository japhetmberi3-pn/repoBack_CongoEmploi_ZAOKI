<?php

namespace App\Services;

use App\Models\Application;
use App\Models\CandidateProfile;
use App\Models\Resume;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Protection des données personnelles (§ 3.5) :
 * - export : ce que ZAOKI conserve sur l'utilisateur (droit d'accès / portabilité) ;
 * - anonymisation : compte supprimé depuis plus de N jours → données identifiantes effacées,
 *   fichiers (CV) supprimés. Les statistiques et l'historique des offres restent cohérents.
 */
class AccountDataExporter
{
    public function __construct(private PrivateFileService $files) {}

    public function export(User $user): array
    {
        $user->load(['roles:id,name', 'candidateProfile.city:id,name', 'candidateProfile.skills:id,name',
            'candidateProfile.educations', 'candidateProfile.experiences', 'candidateProfile.languages',
            'candidateProfile.certifications', 'candidateProfile.resumes', 'activeCompanies:id,public_name,slug']);

        $profile = $user->candidateProfile;

        return [
            'generated_at' => now()->toIso8601String(),
            'platform' => 'ZAOKI',
            'account' => [
                ...$user->only('id', 'name', 'email', 'phone', 'timezone', 'created_at', 'last_login_at',
                    'terms_version', 'terms_accepted_at', 'privacy_version', 'privacy_accepted_at'),
                'account_type' => $user->account_type?->value,
                'email_verified' => $user->email_verified_at !== null,
                'roles' => $user->roles->pluck('name'),
                'notification_preferences' => $user->notification_preferences,
            ],
            'candidate_profile' => $profile ? [
                ...collect($profile->toArray())->except(['user_id', 'resumes', 'deleted_at'])->all(),
                'resumes' => $profile->resumes->map(fn (Resume $r) => $r->only('id', 'title', 'original_name', 'mime_type', 'size', 'is_default', 'created_at')),
            ] : null,
            'applications' => $profile ? Application::where('candidate_profile_id', $profile->id)
                ->with(['jobOffer:id,title,company_id', 'jobOffer.company:id,public_name', 'statusHistories' => fn ($q) => $q->where('visible_to_candidate', true)])
                ->get()
                ->map(fn (Application $a) => [
                    'job_offer' => $a->jobOffer?->title,
                    'company' => $a->jobOffer?->company?->public_name,
                    'status' => $a->status->value,
                    'cover_message' => $a->cover_message,
                    'applied_at' => $a->created_at,
                    'history' => $a->statusHistories->map(fn ($h) => $h->only('to_status', 'created_at')),
                ]) : [],
            'saved_job_offers' => DB::table('saved_job_offers')->where('user_id', $user->id)->pluck('job_offer_id'),
            'companies' => $user->activeCompanies->map(fn ($c) => ['name' => $c->public_name, 'role' => $c->pivot->role?->value ?? $c->pivot->role]),
            'reports_submitted' => DB::table('reports')->where('reporter_id', $user->id)->count(),
        ];
    }

    /** Efface les données identifiantes d'un compte supprimé. Idempotent. */
    public function anonymize(User $user): void
    {
        if ($user->anonymized_at) {
            return;
        }

        $profile = CandidateProfile::withTrashed()->where('user_id', $user->id)->first();

        DB::transaction(function () use ($user, $profile) {
            if ($profile) {
                // CV, y compris ceux déjà supprimés logiquement : fichier effacé puis ligne supprimée définitivement
                Resume::withTrashed()->where('candidate_profile_id', $profile->id)->get()->each(function (Resume $resume) {
                    $this->files->delete($resume->disk, $resume->path);
                    $resume->forceDelete();
                });

                Application::where('candidate_profile_id', $profile->id)->get()->each(function (Application $a) {
                    if ($a->resume_snapshot_path) {
                        $this->files->delete(PrivateFileService::DISK, $a->resume_snapshot_path);
                    }
                    $a->forceFill(['cover_message' => null, 'resume_snapshot_path' => null])->save();
                });

                $profile->educations()->delete();
                $profile->experiences()->delete();
                $profile->languages()->delete();
                $profile->certifications()->delete();
                $profile->skills()->detach();

                $profile->forceFill([
                    'first_name' => 'Compte', 'last_name' => 'supprimé', 'headline' => null, 'bio' => null,
                    'phone' => null, 'whatsapp' => null, 'address' => null, 'birth_date' => null,
                    'portfolio_links' => null, 'visibility' => 'private', 'contact_consent' => false,
                ])->save();
            }

            DB::table('users')->where('id', $user->id)->update([
                'name' => 'Compte supprimé',
                'email' => "supprime-{$user->id}@anonyme.zaoki.invalid",
                'phone' => null,
                'password' => bcrypt(bin2hex(random_bytes(32))),
                'remember_token' => null,
                'notification_preferences' => null,
                'anonymized_at' => now(),
            ]);

            DB::table('notifications')->where('notifiable_type', $user->getMorphClass())->where('notifiable_id', $user->id)->delete();
            $user->tokens()->delete();
        });

        AuditLogger::log('user.anonymized', $user, [], [], 'Durée de conservation écoulée');
    }
}
