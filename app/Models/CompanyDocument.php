<?php

namespace App\Models;

use App\Casts\PlainText;
use App\Enums\CompanyDocumentStatus;
use App\Enums\CompanyDocumentType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class CompanyDocument extends Model
{
    use SoftDeletes;

    protected $fillable = ['type', 'disk', 'path', 'original_name', 'mime_type', 'size', 'expires_at'];

    protected $hidden = ['disk', 'path'];

    protected $casts = [
        'type' => CompanyDocumentType::class,
        'status' => CompanyDocumentStatus::class,
        'reviewed_at' => 'datetime',
        'expires_at' => 'date',
        'decision_reason' => PlainText::class,
        'original_name' => PlainText::class,
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
