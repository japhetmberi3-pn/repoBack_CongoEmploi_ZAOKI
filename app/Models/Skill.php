<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Skill extends Model
{
    protected $fillable = ['name', 'slug', 'is_validated'];

    protected $casts = ['is_validated' => 'boolean'];

    /** Retrouve ou crée une compétence à partir de son libellé (non validée si nouvelle). */
    public static function findOrCreateByName(string $name): self
    {
        $name = trim($name);

        return static::firstOrCreate(
            ['slug' => Str::slug($name)],
            ['name' => $name, 'is_validated' => false],
        );
    }
}
