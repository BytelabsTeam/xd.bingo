<?php

namespace App\Jobs;

use App\Enums\ActionQueue;
use App\Models\User;
use App\Services\AiMatch\AiMatchService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class GenerateAiMatchListJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $viewerId,
        public readonly string $periodDate,
    ) {
        $this->onQueue(ActionQueue::AiMatchDailyReminder->value);
    }

    public function handle(AiMatchService $aiMatch): void
    {
        $viewer = User::query()->find($this->viewerId);
        if ($viewer === null) {
            return;
        }

        $aiMatch->materializeTodayList($viewer, $this->periodDate);
    }
}
