<?php

namespace App\Models;

use App\Enums\ChatProductLine;
use App\Enums\ChatRequestStatus;
use App\Enums\ChatSessionStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ChatSession extends Model
{
    protected $fillable = [
        'product_line',
        'status',
        'member_one_id',
        'member_two_id',
        'direct_chat_pair_key',
        'initiator_id',
        'recipient_id',
        'request_status',
        'request_expires_at',
        'guest_sender_token',
        'anonymous_alias',
        'metadata',
        'member_one_revealed',
        'member_two_revealed',
        'started_at',
        'ended_at',
        'last_message_at',
        'deleted_at',
        'deleted_by',
    ];

    protected function casts(): array
    {
        return [
            'product_line' => ChatProductLine::class,
            'status' => ChatSessionStatus::class,
            'request_status' => ChatRequestStatus::class,
            'request_expires_at' => 'datetime',
            'metadata' => 'array',
            'member_one_revealed' => 'boolean',
            'member_two_revealed' => 'boolean',
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'last_message_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    public function initiator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'initiator_id');
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_id');
    }

    public function scopeDirectRequests(Builder $query): Builder
    {
        return $query->where('product_line', ChatProductLine::DirectRequest);
    }

    public function scopeDirectChat(Builder $query): Builder
    {
        return $query->where('product_line', ChatProductLine::DirectChat);
    }

    public function scopeGameChat(Builder $query): Builder
    {
        return $query->where('product_line', ChatProductLine::Game);
    }

    public function isGameChat(): bool
    {
        return $this->product_line === ChatProductLine::Game;
    }

    public function scopeAnonymousLink(Builder $query): Builder
    {
        return $query->where('product_line', ChatProductLine::AnonymousLink);
    }

    public function scopeAnonymousInbox(Builder $query, int $recipientId): Builder
    {
        return $query->anonymousLink()->where('recipient_id', $recipientId);
    }

    public function scopePendingDirectRequests(Builder $query): Builder
    {
        return $query->directRequests()->whereIn('request_status', [
            ChatRequestStatus::Pending,
            ChatRequestStatus::Waiting,
        ]);
    }

    public function isDirectRequest(): bool
    {
        return $this->product_line === ChatProductLine::DirectRequest;
    }

    public function isDirectChat(): bool
    {
        return $this->product_line === ChatProductLine::DirectChat;
    }

    public function isAnonymousLink(): bool
    {
        return $this->product_line === ChatProductLine::AnonymousLink;
    }

    public function isSupport(): bool
    {
        return $this->product_line === ChatProductLine::Support;
    }

    public function scopeSupport(Builder $query): Builder
    {
        return $query->where('product_line', ChatProductLine::Support);
    }

    public function memberOne(): BelongsTo
    {
        return $this->belongsTo(User::class, 'member_one_id');
    }

    public function memberTwo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'member_two_id');
    }

    public function deletedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ChatMessage::class, 'session_id');
    }

    public function partnerOf(User $user): ?User
    {
        if ($this->member_one_id === $user->id) {
            return $this->memberTwo;
        }

        if ($this->member_two_id === $user->id) {
            return $this->memberOne;
        }

        return null;
    }

    public function includesUser(User $user): bool
    {
        return $this->member_one_id === $user->id || $this->member_two_id === $user->id;
    }

    public function isRevealedFor(User $user): bool
    {
        if ($this->member_one_id === $user->id) {
            return (bool) $this->member_two_revealed;
        }

        if ($this->member_two_id === $user->id) {
            return (bool) $this->member_one_revealed;
        }

        return false;
    }
}
