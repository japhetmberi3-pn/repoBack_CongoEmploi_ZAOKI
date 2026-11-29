<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JobOfferStatusHistory extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['job_offer_id', 'actor_id', 'from_status', 'to_status', 'reason'];

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
