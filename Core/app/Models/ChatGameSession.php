<?php

namespace App\Models;

use App\Enums\ChatGamePhase;
use App\Enums\ChatGameSessionStatus;
use App\Enums\GameType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChatGameSession extends Model
{
    public const MODE_QUIZ_BATTLE_STANDARD = 'standard';

    protected $fillable = [
        'chat_session_id',
        'game_type',
        'mode',
        'status',
        'phase',
        'state',
        'started_by_id',
        'started_at',
        'ended_by_id',
        'ended_at',
    ];

    protected function casts(): array
    {
        return [
            'game_type' => GameType::class,
            // Stored as string so TruthOrDare modes and QuizBattle "standard" can coexist.
            'status' => ChatGameSessionStatus::class,
            'phase' => ChatGamePhase::class,
            'state' => 'array',
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    public function chatSession(): BelongsTo
    {
        return $this->belongsTo(ChatSession::class, 'chat_session_id');
    }

    public function startedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by_id');
    }

    public function endedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ended_by_id');
    }

    public function isActive(): bool
    {
        return $this->status === ChatGameSessionStatus::Active;
    }
}
