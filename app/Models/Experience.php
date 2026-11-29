<?php

namespace App\Models;

use App\Casts\PlainText;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Experience extends Model
{
    protected $table = 'experiences';

    protected $fillable = ['title', 'company_name', 'location', 'contract_type', 'start_date', 'end_date', 'is_current', 'description'];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'is_current' => 'boolean',
        'company_name' => PlainText::class,
        'description' => PlainText::class,
        'location' => PlainText::class,
        'title' => PlainText::class,
    ];

    public function candidateProfile(): BelongsTo
    {
        return $this->belongsTo(CandidateProfile::class);
    }
}
