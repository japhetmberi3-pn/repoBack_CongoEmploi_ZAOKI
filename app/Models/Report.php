<?php

namespace App\Models;

use App\Casts\PlainText;
use App\Enums\ReportCategory;
use App\Enums\ReportStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Report extends Model
{
    protected $fillable = ['reportable_type', 'reportable_id', 'category', 'description'];

    protected $casts = [
        'category' => ReportCategory::class,
        'status' => ReportStatus::class,
        'resolved_at' => 'datetime',
        'description' => PlainText::class,
        'resolution' => PlainText::class,
    ];

    public function reportable(): MorphTo
    {
        return $this->morphTo();
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function actions(): HasMany
    {
        return $this->hasMany(ReportAction::class)->orderBy('created_at');
    }
}
