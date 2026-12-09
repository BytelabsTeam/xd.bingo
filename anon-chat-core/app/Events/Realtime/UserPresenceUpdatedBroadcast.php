<?php

namespace App\Events\Realtime;

use App\Support\RealtimeChannel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class UserPresenceUpdatedBroadcast implements ShouldBroadcastNow
{
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    /**
     * @param  array<string, mixed>  $presence
     */
    public function __construct(
        public readonly int $viewerUserId,
        public readonly int $subjectUserId,
        public readonly array $presence,
    ) {}

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel(RealtimeChannel::user($this->viewerUserId)),
        ];
    }

    public function broadcastAs(): string
    {
        return 'UserPresenceUpdated';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'user_id' => $this->subjectUserId,
            'presence' => $this->presence,
        ];
    }
}
