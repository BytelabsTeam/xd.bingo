<?php

namespace App\Models;

use App\Enums\TruthOrDareMode;
use App\Enums\TruthOrDareQueueStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TruthOrDareQueueEntry extends Model
{
    protected $fillable = [
        'user_id',
        'mode',
        'status',
        'matched_session_id',
        'matched_user_id',
        'join_cost_coins',
        'joined_at',
        'left_at',
    ];

    protected function casts(): array
    {
        return [
            'mode' => TruthOrDareMode::class,
            'status' => TruthOrDareQueueStatus::class,
            'joined_at' => 'datetime',
            'left_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function matchedSession(): BelongsTo
    {
        return $this->belongsTo(ChatSession::class, 'matched_session_id');
    }

    public function matchedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'matched_user_id');
    }
}
