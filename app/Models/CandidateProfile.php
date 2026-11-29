<?php

namespace App\Models;

use App\Casts\PlainText;
use App\Enums\Availability;
use App\Enums\EducationLevel;
use App\Enums\ProfileVisibility;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class CandidateProfile extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'first_name', 'last_name', 'headline', 'bio', 'phone', 'whatsapp', 'city_id', 'address',
        'birth_date', 'availability', 'education_level', 'years_of_experience', 'visibility',
        'contact_consent', 'portfolio_links',
    ];

    protected $casts = [
        'birth_date' => 'date',
        'availability' => Availability::class,
        'education_level' => EducationLevel::class,
        'visibility' => ProfileVisibility::class,
        'contact_consent' => 'boolean',
        'portfolio_links' => 'array',
        'address' => PlainText::class,
        'bio' => PlainText::class,
        'first_name' => PlainText::class,
        'headline' => PlainText::class,
        'last_name' => PlainText::class,
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    public function educations(): HasMany
    {
        return $this->hasMany(Education::class)->orderByDesc('start_date');
    }

    public function experiences(): HasMany
    {
        return $this->hasMany(Experience::class)->orderByDesc('start_date');
    }

    public function languages(): HasMany
    {
        return $this->hasMany(CandidateLanguage::class);
    }

    public function certifications(): HasMany
    {
        return $this->hasMany(Certification::class);
    }

    public function skills(): BelongsToMany
    {
        return $this->belongsToMany(Skill::class, 'candidate_skills')->withPivot('level')->withTimestamps();
    }

    public function resumes(): HasMany
    {
        return $this->hasMany(Resume::class);
    }

    public function defaultResume(): HasOne
    {
        return $this->hasOne(Resume::class)->where('is_default', true);
    }

    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
    }

    public function fullName(): string
    {
        return trim("{$this->first_name} {$this->last_name}");
    }
}
