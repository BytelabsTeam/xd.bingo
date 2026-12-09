<?php

namespace App\Jobs;

use App\Enums\ActionQueue;
use App\Services\Games\QuizBattle\QuizBattleMatcher;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessQuizBattleQueueJob implements ShouldQueue
{
    use Queueable;

    public function __construct()
    {
        $this->onQueue(ActionQueue::MatchingQuizBattleProcess->value);
    }

    public function handle(QuizBattleMatcher $matcher): void
    {
        $matcher->process();
    }
}
