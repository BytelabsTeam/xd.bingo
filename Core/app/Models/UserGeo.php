<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserGeo extends Model
{
    protected $fillable = [
        'user_id',
        'lat',
        'lng',
        'accuracy_m',
        'geohash',
        'recorded_at',
        'is_active',
        'source',
    ];

    protected function casts(): array
    {
        return [
            'lat' => 'float',
            'lng' => 'float',
            'accuracy_m' => 'integer',
            'recorded_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function hasActiveCoordinates(): bool
    {
        return $this->is_active
            && $this->lat !== null
            && $this->lng !== null;
    }
}
