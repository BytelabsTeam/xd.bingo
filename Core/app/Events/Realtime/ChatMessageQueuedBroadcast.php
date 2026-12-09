<?php

namespace App\Events\Realtime;

use App\Events\Realtime\Concerns\BuildsChatMessageReceivedPayload;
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

class ChatMessageQueuedBroadcast implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use BuildsChatMessageReceivedPayload;
    use Dispatchable;
    use InteractsWithSockets;
    use QueuesRealtimeBroadcast;
    use SerializesModels;

    public function __construct(
        ChatMessage $message,
        ChatSession $session,
        User $viewer,
        ?MemberChatInbox $inbox,
        ?string $clientMessageId = null,
    ) {
        $this->message = $message;
        $this->session = $session;
        $this->viewer = $viewer;
        $this->inbox = $inbox;
        $this->clientMessageId = $clientMessageId;
    }

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel(RealtimeChannel::session($this->session->id)),
        ];
    }

    public function broadcastAs(): string
    {
        return 'ChatMessageReceived';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return $this->chatMessageReceivedPayload();
    }
}
