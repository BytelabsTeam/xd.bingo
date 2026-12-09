<?php

namespace App\Events\Realtime;

use App\Events\Realtime\Concerns\BuildsChatMessageSentPayload;
use App\Events\Realtime\Concerns\QueuesRealtimeBroadcast;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\MemberChatInbox;
use App\Models\User;
use App\Support\RealtimeChannel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ChatMessageSentQueuedBroadcast implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use BuildsChatMessageSentPayload;
    use Dispatchable;
    use InteractsWithSockets;
    use QueuesRealtimeBroadcast;
    use SerializesModels;

    public function __construct(
        ChatMessage $message,
        ChatSession $session,
        User $sender,
        ?MemberChatInbox $inbox,
        ?string $clientMessageId = null,
    ) {
        $this->message = $message;
        $this->session = $session;
        $this->sender = $sender;
        $this->inbox = $inbox;
        $this->clientMessageId = $clientMessageId;
    }

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel(RealtimeChannel::user($this->sender->id)),
        ];
    }

    public function broadcastAs(): string
    {
        return 'ChatMessageSent';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return $this->chatMessageSentPayload();
    }
}
