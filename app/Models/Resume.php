<?php

namespace App\Models;

use App\Casts\PlainText;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Resume extends Model
{
    use SoftDeletes;

    protected $fillable = ['title', 'disk', 'path', 'original_name', 'mime_type', 'size', 'is_default'];

    protected $hidden = ['disk', 'path'];

    protected $casts = [
        'is_default' => 'boolean',
        'size' => 'integer',
        'original_name' => PlainText::class,
        'title' => PlainText::class,
    ];

    public function candidateProfile(): BelongsTo
    {
        return $this->belongsTo(CandidateProfile::class);
    }
}
