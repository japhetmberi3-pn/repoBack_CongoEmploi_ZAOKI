<?php

namespace App\Services;

use App\Enums\CompanyDocumentStatus;
use App\Enums\CompanyDocumentType;
use App\Enums\CompanyMemberRole;
use App\Enums\CompanyMemberStatus;
use App\Enums\CompanyVerificationStatus;
use App\Models\Company;
use App\Models\CompanyDocument;
use App\Models\CompanyVerification;
use App\Models\Role;
use App\Models\User;
use App\Notifications\CompanyVerificationDecided;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CompanyService
{
    public function __construct(private PrivateFileService $files) {}

    public function create(User $owner, array $data): Company
    {
        return DB::transaction(function () use ($owner, $data) {
            $company = new Company($data);
            $company->slug = $this->uniqueSlug($data['public_name']);
            $company->created_by = $owner->id;
            $company->verification_status = CompanyVerificationStatus::Unverified;
            $company->save();

            $company->members()->attach($owner->id, [
                'role' => CompanyMemberRole::Owner->value,
                'status' => CompanyMemberStatus::Active->value,
            ]);

            if (! $owner->hasRole(Role::RECRUITER)) {
                $owner->assignRole(Role::RECRUITER);
            }

            AuditLogger::log('company.created', $company, [], $company->only('legal_name', 'public_name'));

            return $company;
        });
    }

    public function uploadDocument(Company $company, User $uploader, UploadedFile $file, string $type, ?string $expiresAt): CompanyDocument
    {
        $stored = $this->files->store($file, "companies/{$company->id}/documents");

        $document = new CompanyDocument([...$stored, 'type' => $type, 'expires_at' => $expiresAt]);
        $document->company()->associate($company);
        $document->uploaded_by = $uploader->id;
        $document->status = CompanyDocumentStatus::Pending;
        $document->save();

        // Le dépôt d'un justificatif déclenche la demande de vérification
        if (in_array($company->verification_status, [CompanyVerificationStatus::Unverified, CompanyVerificationStatus::Rejected], true)) {
            $this->changeVerificationStatus($company, CompanyVerificationStatus::Pending, $uploader, 'Justificatif déposé');
        }

        return $document;
    }

    public function reviewDocument(CompanyDocument $document, CompanyDocumentStatus $status, User $reviewer, ?string $reason): CompanyDocument
    {
        $old = $document->status;
        $document->status = $status;
        $document->reviewed_by = $reviewer->id;
        $document->reviewed_at = now();
        $document->decision_reason = $reason;
        $document->save();

        AuditLogger::log('company_document.reviewed', $document, ['status' => $old->value], ['status' => $status->value], $reason);

        return $document;
    }

    public function decideVerification(Company $company, CompanyVerificationStatus $status, User $moderator, string $reason): Company
    {
        if ($status === CompanyVerificationStatus::Verified) {
            $approved = $company->documents()->where('status', CompanyDocumentStatus::Approved->value)->pluck('type')
                ->map(fn ($type) => $type instanceof CompanyDocumentType ? $type->value : $type);

            if ($approved->isEmpty()) {
                throw ValidationException::withMessages([
                    'status' => 'Au moins un justificatif approuvé est requis pour vérifier une entreprise.',
                ]);
            }

            $missing = collect(config('zaoki.verification.required_documents'))->diff($approved);

            if ($missing->isNotEmpty()) {
                $labels = $missing->map(fn ($t) => CompanyDocumentType::tryFrom($t)?->label() ?? $t)->implode(', ');

                throw ValidationException::withMessages([
                    'status' => "Justificatif(s) obligatoire(s) non approuvé(s) : $labels.",
                ]);
            }
        }

        $company = $this->changeVerificationStatus($company, $status, $moderator, $reason);

        foreach ($company->activeMembers as $member) {
            $member->notify(new CompanyVerificationDecided($company, $reason));
        }

        return $company;
    }

    public function changeVerificationStatus(Company $company, CompanyVerificationStatus $status, User $actor, ?string $reason): Company
    {
        return DB::transaction(function () use ($company, $status, $actor, $reason) {
            $from = $company->verification_status;
            $company->verification_status = $status;

            if ($status === CompanyVerificationStatus::Verified) {
                $company->verified_at = now();
                $company->verified_by = $actor->id;
            }

            $company->save();

            CompanyVerification::create([
                'company_id' => $company->id,
                'actor_id' => $actor->id,
                'from_status' => $from?->value,
                'to_status' => $status->value,
                'reason' => $reason,
            ]);

            AuditLogger::log('company.verification_changed', $company, ['status' => $from?->value], ['status' => $status->value], $reason);

            return $company;
        });
    }

    public function addMember(Company $company, User $user, CompanyMemberRole $role, User $by): void
    {
        // Sans formule active, seul le propriétaire gère l'entreprise
        $plan = $company->currentPlan();
        $max = $plan ? $plan->max_recruiters : 1;

        if ($max !== null && $company->activeMembers()->count() >= $max) {
            throw ValidationException::withMessages(['email' => "Votre formule autorise $max recruteur(s). Passez à une formule supérieure pour en ajouter."]);
        }

        $company->members()->syncWithoutDetaching([$user->id => [
            'role' => $role->value,
            'status' => CompanyMemberStatus::Active->value,
            'invited_by' => $by->id,
        ]]);

        if (! $user->hasRole(Role::RECRUITER)) {
            $user->assignRole(Role::RECRUITER, $by);
        }

        AuditLogger::log('company.member_added', $company, [], ['user_id' => $user->id, 'role' => $role->value]);
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'entreprise';
        $slug = $base;
        $i = 2;

        while (Company::withTrashed()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
