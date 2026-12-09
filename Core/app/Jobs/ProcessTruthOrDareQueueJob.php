<?php

namespace App\Jobs;

use App\Enums\ActionQueue;
use App\Services\Games\TruthOrDare\TruthOrDareMatcher;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessTruthOrDareQueueJob implements ShouldQueue
{
    use Queueable;

    public function __construct()
    {
        $this->onQueue(ActionQueue::MatchingTruthOrDareProcess->value);
    }

    public function handle(TruthOrDareMatcher $matcher): void
    {
        $matcher->process();
    }
}
