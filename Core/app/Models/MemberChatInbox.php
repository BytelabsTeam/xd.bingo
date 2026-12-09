<?php

namespace App\Models;

use App\Enums\ChatProductLine;
use App\Enums\ProfileVisibility;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class MemberChatInbox extends Model
{
    use SoftDeletes;

    protected $table = 'member_chat_inbox';

    protected $fillable = [
        'user_id',
        'session_id',
        'product_line',
        'last_message_at',
        'last_message_id',
        'history_cleared_before_message_id',
        'last_message_preview',
        'last_read_message_id',
        'unread_count',
        'partner_last_read_message_id',
        'last_message_reactions_summary',
        'partner_user_id',
        'partner_display_name',
        'partner_visibility',
        'is_active',
        'pinned_at',
        'muted_at',
    ];

    protected function casts(): array
    {
        return [
            'product_line' => ChatProductLine::class,
            'partner_visibility' => ProfileVisibility::class,
            'last_message_at' => 'datetime',
            'last_message_reactions_summary' => 'array',
            'is_active' => 'boolean',
            'pinned_at' => 'datetime',
            'muted_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(ChatSession::class, 'session_id');
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'partner_user_id');
    }

    public function lastMessage(): BelongsTo
    {
        return $this->belongsTo(ChatMessage::class, 'last_message_id');
    }
}
