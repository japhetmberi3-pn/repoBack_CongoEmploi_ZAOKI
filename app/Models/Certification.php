<?php

namespace App\Models;

use App\Casts\PlainText;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Certification extends Model
{
    protected $table = 'certifications';

    protected $fillable = ['name', 'issuer', 'issued_at', 'expires_at', 'credential_url'];

    protected $casts = [
        'issued_at' => 'date',
        'expires_at' => 'date',
        'issuer' => PlainText::class,
        'name' => PlainText::class,
    ];

    public function candidateProfile(): BelongsTo
    {
        return $this->belongsTo(CandidateProfile::class);
    }
}
