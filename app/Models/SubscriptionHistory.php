<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SubscriptionHistory extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['subscription_id', 'actor_id', 'action', 'changes', 'note'];

    protected $casts = ['changes' => 'array'];
}
