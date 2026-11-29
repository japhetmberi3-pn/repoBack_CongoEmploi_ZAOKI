<?php

namespace App\Models;

use App\Casts\PlainText;
use App\Enums\AccountStatus;
use App\Enums\AccountType;
use App\Enums\CompanyMemberRole;
use App\Enums\CompanyMemberStatus;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    protected $fillable = [
        'name', 'email', 'phone', 'password', 'account_type', 'timezone',
        'terms_accepted_at', 'terms_version', 'privacy_accepted_at', 'privacy_version',
        'notification_preferences',
    ];

    protected $hidden = ['password', 'remember_token'];

    private ?Collection $permissionCache = null;

    protected function casts(): array
    {
        return [
            'name' => PlainText::class,
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'account_type' => AccountType::class,
            'status' => AccountStatus::class,
            'locked_until' => 'datetime',
            'last_login_at' => 'datetime',
            'terms_accepted_at' => 'datetime',
            'privacy_accepted_at' => 'datetime',
            'notification_preferences' => 'array',
            'anonymized_at' => 'datetime',
        ];
    }

    // ---------------------------------------------------------------- Relations

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class)->withPivot('assigned_by', 'created_at');
    }

    public function candidateProfile(): HasOne
    {
        return $this->hasOne(CandidateProfile::class);
    }

    public function companies(): BelongsToMany
    {
        return $this->belongsToMany(Company::class, 'company_users')
            ->using(CompanyUser::class)
            ->withPivot('id', 'role', 'status', 'job_title')
            ->withTimestamps();
    }

    public function activeCompanies(): BelongsToMany
    {
        return $this->companies()->wherePivot('status', CompanyMemberStatus::Active->value);
    }

    public function savedJobOffers(): BelongsToMany
    {
        return $this->belongsToMany(JobOffer::class, 'saved_job_offers')->withPivot('created_at');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class);
    }

    // ---------------------------------------------------- Rôles et permissions

    public function hasRole(string ...$roles): bool
    {
        return $this->roles->pluck('name')->intersect($roles)->isNotEmpty();
    }

    public function permissionNames(): Collection
    {
        return $this->permissionCache ??= $this->roles()
            ->with('permissions:id,name')
            ->get()
            ->flatMap(fn (Role $role) => $role->permissions->pluck('name'))
            ->unique()
            ->values();
    }

    public function hasPermission(string $permission): bool
    {
        return $this->hasRole('admin') || $this->permissionNames()->contains($permission);
    }

    public function assignRole(string $role, ?User $by = null): void
    {
        $roleModel = Role::where('name', $role)->firstOrFail();
        $this->roles()->syncWithoutDetaching([$roleModel->id => ['assigned_by' => $by?->id, 'created_at' => now()]]);
        $this->unsetRelation('roles');
        $this->permissionCache = null;
    }

    public function removeRole(string $role): void
    {
        $this->roles()->detach(Role::where('name', $role)->value('id'));
        $this->unsetRelation('roles');
        $this->permissionCache = null;
    }

    // ------------------------------------------------------------------ Statut

    public function isActive(): bool
    {
        return $this->status === AccountStatus::Active
            || ($this->status === AccountStatus::Locked && $this->locked_until?->isPast());
    }

    public function isLocked(): bool
    {
        return $this->status === AccountStatus::Locked && $this->locked_until?->isFuture();
    }

    public function isBlocked(): bool
    {
        return $this->status === AccountStatus::Blocked;
    }

    /** Le recruteur est-il membre actif de cette entreprise ? */
    public function belongsToCompany(Company|int $company): bool
    {
        $companyId = $company instanceof Company ? $company->id : $company;

        return $this->activeCompanies()->whereKey($companyId)->exists();
    }

    public function companyRole(Company $company): ?CompanyMemberRole
    {
        $role = $this->activeCompanies()->whereKey($company->id)->first()?->pivot->role;

        return $role instanceof CompanyMemberRole ? $role : CompanyMemberRole::tryFrom((string) $role);
    }

    public function wantsNotification(string $channel, string $event): bool
    {
        return (bool) data_get($this->notification_preferences, "$event.$channel", true);
    }
}
