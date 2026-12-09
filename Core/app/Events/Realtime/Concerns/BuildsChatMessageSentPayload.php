<?php

namespace App\Events\Realtime\Concerns;

use App\Http\Resources\ChatMessageRealtimeResource;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\MemberChatInbox;
use App\Models\User;

trait BuildsChatMessageSentPayload
{
    public readonly ChatMessage $message;

    public readonly ChatSession $session;

    public readonly User $sender;

    public readonly ?MemberChatInbox $inbox;

    public readonly ?string $clientMessageId;

    /**
     * @return array<string, mixed>
     */
    protected function chatMessageSentPayload(): array
    {
        return (new ChatMessageRealtimeResource(
            $this->message,
            $this->inbox,
            $this->sender,
            $this->clientMessageId,
        ))->resolve();
    }
}
