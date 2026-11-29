<?php

namespace App\Models;

use App\Casts\PlainText;
use App\Casts\SafeHtml;
use App\Enums\CompanyMemberStatus;
use App\Enums\CompanyVerificationStatus;
use App\Enums\SubscriptionStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Company extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'legal_name', 'public_name', 'slug', 'registration_number', 'sector_id', 'description',
        'address', 'city_id', 'email', 'phone', 'whatsapp', 'website', 'size_range',
    ];

    protected $casts = [
        'verification_status' => CompanyVerificationStatus::class,
        'verified_at' => 'datetime',
        'can_publish_unverified' => 'boolean',
        'address' => PlainText::class,
        'legal_name' => PlainText::class,
        'public_name' => PlainText::class,
        'registration_number' => PlainText::class,
        'description' => SafeHtml::class,
    ];

    public function getRouteKeyName(): string
    {
        return 'id';
    }

    public function sector(): BelongsTo
    {
        return $this->belongsTo(Sector::class);
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'company_users')
            ->using(CompanyUser::class)
            ->withPivot('id', 'role', 'status', 'job_title', 'invited_by')
            ->withTimestamps();
    }

    public function activeMembers(): BelongsToMany
    {
        return $this->members()->wherePivot('status', CompanyMemberStatus::Active->value);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(CompanyDocument::class);
    }

    public function verifications(): HasMany
    {
        return $this->hasMany(CompanyVerification::class)->latest('created_at');
    }

    public function jobOffers(): HasMany
    {
        return $this->hasMany(JobOffer::class);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function activeSubscription(): HasOne
    {
        // Les contraintes sont passées à ofMany() : sinon la sous-requête MAX(starts_at) pourrait retenir
        // un abonnement annulé ou un renouvellement futur, et masquer l'abonnement réellement en cours.
        $current = fn ($q) => $q->where('status', SubscriptionStatus::Active->value)
            ->where(fn ($w) => $w->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($w) => $w->whereNull('ends_at')->orWhere('ends_at', '>', now()));

        return $this->hasOne(Subscription::class)->ofMany(['starts_at' => 'max', 'id' => 'max'], $current);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function reports(): MorphMany
    {
        return $this->morphMany(Report::class, 'reportable');
    }

    public function isVerified(): bool
    {
        return $this->verification_status === CompanyVerificationStatus::Verified;
    }

    /** Règle 3.4 : publication réservée aux entreprises vérifiées, sauf dérogation. */
    public function canPublish(): bool
    {
        return $this->isVerified() || $this->can_publish_unverified;
    }

    /**
     * Plan effectif : abonnement actif, sinon plan par défaut s'il en existe un.
     * Modèle ZAOKI : aucun plan par défaut, la publication est payante pour les recruteurs.
     */
    public function currentPlan(): ?Plan
    {
        return $this->activeSubscription?->plan ?? Plan::where('is_default', true)->first();
    }
}
