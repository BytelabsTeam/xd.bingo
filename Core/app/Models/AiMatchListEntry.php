<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiMatchListEntry extends Model
{
    protected $fillable = [
        'viewer_id',
        'period_date',
        'candidate_id',
        'rank',
        'match_score',
        'photo_visible',
        'unlocked_at',
        'active_chat_backfill',
    ];

    protected function casts(): array
    {
        return [
            'period_date' => 'date',
            'photo_visible' => 'boolean',
            'unlocked_at' => 'datetime',
            'active_chat_backfill' => 'boolean',
        ];
    }

    public function viewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'viewer_id');
    }

    public function candidate(): BelongsTo
    {
        return $this->belongsTo(User::class, 'candidate_id');
    }

    public function isUnlocked(): bool
    {
        return $this->unlocked_at !== null || $this->photo_visible;
    }
}
