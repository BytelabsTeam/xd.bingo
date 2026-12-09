<?php

namespace App\Events\Realtime;

use App\Events\Realtime\Concerns\QueuesRealtimeBroadcast;
use App\Support\RealtimeChannel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class TypingUpdatedQueuedBroadcast implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable;
    use InteractsWithSockets;
    use QueuesRealtimeBroadcast;
    use SerializesModels;

    public function __construct(
        public readonly int $sessionId,
        public readonly int $userId,
        public readonly bool $isTyping,
    ) {}

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel(RealtimeChannel::session($this->sessionId)),
        ];
    }

    public function broadcastAs(): string
    {
        return 'TypingUpdated';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'session_id' => $this->sessionId,
            'user_id' => $this->userId,
            'is_typing' => $this->isTyping,
        ];
    }
}
