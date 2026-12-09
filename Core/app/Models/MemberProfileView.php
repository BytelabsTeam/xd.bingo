<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MemberProfileView extends Model
{
    protected $fillable = [
        'viewer_id',
        'viewed_id',
        'unlocked_at',
        'last_viewed_at',
        'chat_session_id',
    ];

    protected function casts(): array
    {
        return [
            'unlocked_at' => 'datetime',
            'last_viewed_at' => 'datetime',
        ];
    }

    public function viewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'viewer_id');
    }

    public function viewed(): BelongsTo
    {
        return $this->belongsTo(User::class, 'viewed_id');
    }

    public function chatSession(): BelongsTo
    {
        return $this->belongsTo(ChatSession::class, 'chat_session_id');
    }

    public function isUnlocked(): bool
    {
        return $this->unlocked_at !== null;
    }
}
