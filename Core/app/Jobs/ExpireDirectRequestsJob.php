<?php

namespace App\Jobs;

use App\Enums\ActionQueue;
use App\Services\DirectRequest\DirectRequestService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ExpireDirectRequestsJob implements ShouldQueue
{
    use Queueable;

    public function __construct()
    {
        $this->onQueue(ActionQueue::DirectRequestExpire->value);
    }

    public function handle(DirectRequestService $directRequests): void
    {
        $directRequests->expireDueRequests();
    }
}
