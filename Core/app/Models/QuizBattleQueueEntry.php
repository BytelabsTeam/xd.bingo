<?php

namespace App\Models;

use App\Enums\Gender;
use App\Enums\QuizBattleQueueStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuizBattleQueueEntry extends Model
{
    protected $fillable = [
        'user_id',
        'opponent_gender',
        'status',
        'matched_session_id',
        'matched_user_id',
        'matched_game_session_id',
        'join_cost_coins',
        'joined_at',
        'left_at',
    ];

    protected function casts(): array
    {
        return [
            'opponent_gender' => Gender::class,
            'status' => QuizBattleQueueStatus::class,
            'joined_at' => 'datetime',
            'left_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function matchedSession(): BelongsTo
    {
        return $this->belongsTo(ChatSession::class, 'matched_session_id');
    }

    public function matchedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'matched_user_id');
    }

    public function matchedGameSession(): BelongsTo
    {
        return $this->belongsTo(ChatGameSession::class, 'matched_game_session_id');
    }
}
