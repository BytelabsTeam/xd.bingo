<?php

namespace App\Jobs;

use App\Enums\ActionQueue;
use App\Services\Chat\NeverChattedMembersStore;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class DispatchNeverChattedRebuildJob implements ShouldQueue
{
    use Queueable;

    public function __construct()
    {
        $this->onQueue(ActionQueue::DirectRequestExpire->value);
    }

    public function handle(NeverChattedMembersStore $store): void
    {
        $store->runScheduledRebuild();
    }
}
