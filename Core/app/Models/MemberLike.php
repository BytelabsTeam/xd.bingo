<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MemberLike extends Model
{
    protected $fillable = [
        'liker_id',
        'liked_id',
        'unlocked_at',
        'matched_at',
        'chat_session_id',
    ];

    protected function casts(): array
    {
        return [
            'unlocked_at' => 'datetime',
            'matched_at' => 'datetime',
        ];
    }

    public function liker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'liker_id');
    }

    public function liked(): BelongsTo
    {
        return $this->belongsTo(User::class, 'liked_id');
    }

    public function chatSession(): BelongsTo
    {
        return $this->belongsTo(ChatSession::class, 'chat_session_id');
    }

    public function isUnlocked(): bool
    {
        return $this->unlocked_at !== null;
    }

    public function isMatched(): bool
    {
        return $this->matched_at !== null;
    }
}
