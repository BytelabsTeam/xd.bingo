<?php

namespace App\Models;

use App\Enums\QuizBattleFeedbackVote;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuizBattleQuestionFeedback extends Model
{
    protected $table = 'quiz_battle_question_feedback';

    protected $fillable = [
        'question_id',
        'user_id',
        'game_session_id',
        'vote',
    ];

    protected function casts(): array
    {
        return [
            'vote' => QuizBattleFeedbackVote::class,
        ];
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(QuizBattleQuestion::class, 'question_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function gameSession(): BelongsTo
    {
        return $this->belongsTo(ChatGameSession::class, 'game_session_id');
    }
}
