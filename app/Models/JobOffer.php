<?php

namespace App\Models;

use App\Casts\PlainText;
use App\Casts\SafeHtml;
use App\Enums\ContractType;
use App\Enums\EducationLevel;
use App\Enums\JobOfferStatus;
use App\Enums\JobOfferType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class JobOffer extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'company_id', 'title', 'summary', 'description', 'type', 'contract_type', 'city_id',
        'sector_id', 'location', 'is_remote', 'education_level', 'min_experience_years',
        'salary_min', 'salary_max', 'salary_currency', 'salary_period', 'positions', 'max_applications', 'expires_at',
    ];

    protected $casts = [
        'type' => JobOfferType::class,
        'contract_type' => ContractType::class,
        'education_level' => EducationLevel::class,
        'status' => JobOfferStatus::class,
        'is_remote' => 'boolean',
        'is_featured' => 'boolean',
        'submitted_at' => 'datetime',
        'published_at' => 'datetime',
        'expires_at' => 'datetime',
        'filled_at' => 'datetime',
        'closed_at' => 'datetime',
        'moderated_at' => 'datetime',
        'draft_reminded_at' => 'datetime',
        'expiry_reminded_at' => 'datetime',
        'location' => PlainText::class,
        'moderation_reason' => PlainText::class,
        'summary' => PlainText::class,
        'title' => PlainText::class,
        'description' => SafeHtml::class,
    ];

    protected static function booted(): void
    {
        static::creating(function (self $job) {
            $job->slug ??= static::uniqueSlug($job->title);
        });

        // Réarme les relances automatiques quand la situation change
        static::updating(function (self $job) {
            if ($job->isDirty('expires_at')) {
                $job->expiry_reminded_at = null;
            }

            if ($job->isDirty(['title', 'description', 'summary', 'status'])) {
                $job->draft_reminded_at = null;
            }
        });
    }

    public static function uniqueSlug(string $title): string
    {
        $base = Str::slug(Str::limit($title, 80, '')) ?: 'offre';

        do {
            $slug = $base.'-'.Str::lower(Str::random(6));
        } while (static::withTrashed()->where('slug', $slug)->exists());

        return $slug;
    }

    // ---------------------------------------------------------------- Relations

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    public function sector(): BelongsTo
    {
        return $this->belongsTo(Sector::class);
    }

    public function skills(): BelongsToMany
    {
        return $this->belongsToMany(Skill::class, 'job_skills')->withPivot('is_required');
    }

    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(JobOfferStatusHistory::class)->latest('created_at');
    }

    public function reports(): MorphMany
    {
        return $this->morphMany(Report::class, 'reportable');
    }

    // ------------------------------------------------------------------ Scopes

    /** Offres visibles publiquement : publiées et non expirées. */
    public function scopePubliclyVisible(Builder $query): Builder
    {
        return $query->where('status', JobOfferStatus::Published->value)
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    // ------------------------------------------------------------------ Règles

    /** Offre en ligne (publiée, non expirée) : visible et indexable, même si elle est complète. */
    public function isOnline(): bool
    {
        return $this->status === JobOfferStatus::Published
            && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    /** Offre en ligne qui accepte encore des candidatures (il reste des places). */
    public function isOpenForApplications(): bool
    {
        return $this->isOnline() && ! $this->isFull();
    }

    /** Toutes les places de candidature sont prises (max_applications atteint). */
    public function isFull(): bool
    {
        return $this->max_applications !== null && $this->applications_count >= $this->max_applications;
    }

    /** Places de candidature restantes (null = illimité). */
    public function placesLeft(): ?int
    {
        return $this->max_applications === null ? null : max(0, $this->max_applications - $this->applications_count);
    }

    /** Clé de cache « offre complète » : refus immédiat, sans requête en base, des candidatures en trop. */
    public static function fullCacheKey(int $id): string
    {
        return "job-offer:$id:full";
    }
}
