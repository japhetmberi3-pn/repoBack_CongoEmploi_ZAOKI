<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Plan extends Model
{
    protected $fillable = [
        'name', 'slug', 'description', 'price', 'currency', 'billing_period', 'max_active_jobs',
        'job_duration_days', 'max_recruiters', 'features', 'is_active', 'is_default', 'sort_order',
    ];

    protected $casts = [
        'features' => 'array',
        'is_active' => 'boolean',
        'is_default' => 'boolean',
    ];
}
