<?php

namespace App\Models;

use App\Enums\MediaKind;
use App\Enums\MediaViewMode;
use App\Enums\MessageContentType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ChatMessage extends Model
{
    use SoftDeletes;

    public $timestamps = false;

    protected $fillable = [
        'session_id',
        'sender_id',
        'client_message_id',
        'reply_to_message_id',
        'guest_sender_token',
        'content_type',
        'body',
        'media_ref',
        'media_kind',
        'media_view_mode',
        'media_view_duration_seconds',
        'system_event',
        'metadata',
        'seen_at',
        'liked_at',
        'anonymous_alias',
        'created_at',
        'edited_at',
    ];

    protected function casts(): array
    {
        return [
            'content_type' => MessageContentType::class,
            'metadata' => 'array',
            'media_kind' => MediaKind::class,
            'media_view_mode' => MediaViewMode::class,
            'seen_at' => 'datetime',
            'liked_at' => 'datetime',
            'created_at' => 'datetime',
            'edited_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(ChatSession::class, 'session_id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function replyTo(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reply_to_message_id');
    }

    public function reactions(): HasMany
    {
        return $this->hasMany(ChatMessageReaction::class, 'message_id');
    }
}
