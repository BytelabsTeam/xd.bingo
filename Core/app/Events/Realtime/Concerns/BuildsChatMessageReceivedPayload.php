<?php

namespace App\Events\Realtime\Concerns;

use App\Http\Resources\ChatMessageRealtimeResource;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\MemberChatInbox;
use App\Models\User;

trait BuildsChatMessageReceivedPayload
{
    public readonly ChatMessage $message;

    public readonly ChatSession $session;

    public readonly User $viewer;

    public readonly ?MemberChatInbox $inbox;

    public readonly ?string $clientMessageId;

    /**
     * @return array<string, mixed>
     */
    protected function chatMessageReceivedPayload(): array
    {
        return (new ChatMessageRealtimeResource(
            $this->message,
            $this->inbox,
            $this->viewer,
            $this->clientMessageId,
        ))->resolve();
    }
}
