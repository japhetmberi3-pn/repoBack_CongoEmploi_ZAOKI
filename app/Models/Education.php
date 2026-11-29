<?php

namespace App\Models;

use App\Casts\PlainText;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Education extends Model
{
    protected $table = 'educations';

    protected $fillable = ['institution', 'degree', 'field_of_study', 'level', 'start_date', 'end_date', 'is_current', 'description'];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'is_current' => 'boolean',
        'degree' => PlainText::class,
        'description' => PlainText::class,
        'field_of_study' => PlainText::class,
        'institution' => PlainText::class,
    ];

    public function candidateProfile(): BelongsTo
    {
        return $this->belongsTo(CandidateProfile::class);
    }
}
