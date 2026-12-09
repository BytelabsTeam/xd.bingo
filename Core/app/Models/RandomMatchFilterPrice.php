<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RandomMatchFilterPrice extends Model
{
    protected $fillable = [
        'filter_type_id',
        'coin_cost',
        'effective_from',
        'effective_until',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'effective_from' => 'datetime',
            'effective_until' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    public function filterType(): BelongsTo
    {
        return $this->belongsTo(RandomMatchFilterType::class, 'filter_type_id');
    }
}
