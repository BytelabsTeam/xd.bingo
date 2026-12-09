<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Country extends Model
{
    protected $fillable = ['name', 'slug', 'sort_order'];

    public function provinces(): HasMany
    {
        return $this->hasMany(Province::class);
    }
}
