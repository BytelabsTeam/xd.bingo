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

class AdminBatchAcceptedBroadcast implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable;
    use InteractsWithSockets;
    use QueuesRealtimeBroadcast;
    use SerializesModels;

    public function __construct(
        public readonly int $userId,
        public readonly string $operationId,
        public readonly string $op,
        public readonly int $queuedCount,
    ) {}

    /** @return array<int, PrivateChannel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel(RealtimeChannel::user($this->userId))];
    }

    public function broadcastAs(): string
    {
        return 'AdminBatchAccepted';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return [
            'operation_id' => $this->operationId,
            'op' => $this->op,
            'queued_count' => $this->queuedCount,
        ];
    }
}
