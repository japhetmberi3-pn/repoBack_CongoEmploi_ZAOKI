<?php

namespace App\Models;

use App\Casts\PlainText;
use App\Enums\InterviewMode;
use App\Enums\InterviewStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Interview extends Model
{
    protected $fillable = [
        'scheduled_at', 'duration_minutes', 'mode', 'location', 'meeting_url', 'phone', 'instructions',
    ];

    protected $casts = [
        'scheduled_at' => 'datetime',
        'responded_at' => 'datetime',
        'reminded_at' => 'datetime',
        'upcoming_reminded_at' => 'datetime',
        'cancellation_reason' => PlainText::class,
        'mode' => InterviewMode::class,
        'status' => InterviewStatus::class,
        'candidate_comment' => PlainText::class,
        'instructions' => PlainText::class,
        'location' => PlainText::class,
    ];

    protected static function booted(): void
    {
        // Un entretien reprogrammé peut de nouveau faire l'objet d'une relance
        static::updating(function (self $interview) {
            if ($interview->isDirty('scheduled_at')) {
                $interview->reminded_at = null;
                $interview->upcoming_reminded_at = null;
            }
        });
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    public function proposer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'proposed_by');
    }
}
