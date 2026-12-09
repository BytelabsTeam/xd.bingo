<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RandomMatchQueueFilter extends Model
{
    protected $fillable = [
        'queue_entry_id',
        'filter_type_id',
        'filter_value',
        'charged_coins',
    ];

    protected function casts(): array
    {
        return [
            'filter_value' => 'array',
        ];
    }

    public function queueEntry(): BelongsTo
    {
        return $this->belongsTo(RandomMatchQueueEntry::class, 'queue_entry_id');
    }

    public function filterType(): BelongsTo
    {
        return $this->belongsTo(RandomMatchFilterType::class, 'filter_type_id');
    }
}
