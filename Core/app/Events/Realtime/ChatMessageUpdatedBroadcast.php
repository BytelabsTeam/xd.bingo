<?php

namespace App\Events\Realtime;

use App\Events\Realtime\Concerns\QueuesRealtimeBroadcast;
use App\Http\Resources\ChatMessageResource;
use App\Models\ChatMessage;
use App\Models\MemberChatInbox;
use App\Models\User;
use App\Support\RealtimeChannel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ChatMessageUpdatedBroadcast implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable;
    use InteractsWithSockets;
    use QueuesRealtimeBroadcast;
    use SerializesModels;

    public function __construct(
        public readonly ChatMessage $message,
        public readonly User $viewer,
        public readonly ?MemberChatInbox $inbox,
    ) {}

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel(RealtimeChannel::session($this->message->session_id)),
        ];
    }

    public function broadcastAs(): string
    {
        return 'ChatMessageUpdated';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'viewer_user_id' => $this->viewer->id,
            'message' => (new ChatMessageResource($this->message, $this->inbox, $this->viewer))->resolve(),
        ];
    }
}
