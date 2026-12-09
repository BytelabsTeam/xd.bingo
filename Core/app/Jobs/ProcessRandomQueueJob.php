<?php

namespace App\Jobs;

use App\Enums\ActionQueue;
use App\Services\Matching\RandomMatcher;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessRandomQueueJob implements ShouldQueue
{
    use Queueable;

    public function __construct()
    {
        $this->onQueue(ActionQueue::MatchingRandomMatchProcess->value);
    }

    public function handle(RandomMatcher $matcher): void
    {
        $matcher->process();
    }
}
