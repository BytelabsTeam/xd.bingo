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

class ChatFetchFailedBroadcast implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable;
    use InteractsWithSockets;
    use QueuesRealtimeBroadcast;
    use SerializesModels;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public readonly string $channelKind,
        public readonly int $channelId,
        public readonly array $payload,
    ) {}

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        $name = $this->channelKind === 'session'
            ? RealtimeChannel::session($this->channelId)
            : RealtimeChannel::user($this->channelId);

        return [
            new PrivateChannel($name),
        ];
    }

    public function broadcastAs(): string
    {
        return 'ChatFetchFailed';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return $this->payload;
    }
}
