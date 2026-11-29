<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    protected $fillable = ['key', 'value', 'description'];

    protected $casts = ['value' => 'json'];

    public static function get(string $key, mixed $default = null): mixed
    {
        return Cache::remember("setting:$key", 3600, fn () => static::where('key', $key)->first()?->value) ?? $default;
    }

    protected static function booted(): void
    {
        static::saved(fn (self $s) => Cache::forget("setting:{$s->key}"));
    }
}
