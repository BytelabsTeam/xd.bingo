<?php

namespace App\Events\Realtime\Concerns;

use App\Enums\ActionQueue;

trait QueuesRealtimeBroadcast
{
    public function broadcastQueue(): string
    {
        return ActionQueue::RealtimeBroadcast->value;
    }
}
