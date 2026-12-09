<?php

namespace App\Models;

use App\Enums\ConversationState;
use App\DTO\Conversation\ConversationContext;
use Illuminate\Database\Eloquent\Model;

class TelegramConversation extends Model
{
    protected $fillable = [
        'external_user_id',
        'core_user_id',
        'state',
        'context',
        'last_update_id',
    ];

    protected function casts(): array
    {
        return [
            'context' => 'array',
            'core_user_id' => 'integer',
            'last_update_id' => 'integer',
        ];
    }

    public function stateEnum(): ConversationState
    {
        return ConversationState::from($this->state);
    }

    public function contextDto(): ConversationContext
    {
        return ConversationContext::fromArray($this->context);
    }
}
