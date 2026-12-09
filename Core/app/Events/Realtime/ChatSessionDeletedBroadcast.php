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

class ChatSessionDeletedBroadcast implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable;
    use InteractsWithSockets;
    use QueuesRealtimeBroadcast;
    use SerializesModels;

    /**
     * @param  array{
     *     session_id: int,
     *     for_both: bool,
     *     deleted_by_user_id: int,
     *     deleted_at: string,
     *     history_cleared_before_message_id: int|null
     * }  $payload
     */
    public function __construct(
        public readonly int $userId,
        public readonly array $payload,
    ) {}

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel(RealtimeChannel::user($this->userId)),
        ];
    }

    public function broadcastAs(): string
    {
        return 'ChatSessionDeleted';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return $this->payload;
    }
}
