<?php

namespace App\Jobs;

use App\Enums\ActionQueue;
use App\Models\User;
use App\Services\AiMatch\AiMatchReminderService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendAiMatchDailyReminderChunkJob implements ShouldQueue
{
    use Queueable;

    /** @param  list<int>  $userIds */
    public function __construct(
        public readonly array $userIds,
        public readonly string $periodDate,
    ) {
        $this->onQueue(ActionQueue::AiMatchDailyReminder->value);
    }

    public function handle(AiMatchReminderService $reminders): void
    {
        $users = User::query()->whereIn('id', $this->userIds)->get();

        foreach ($users as $user) {
            $reminders->remindUser($user, $this->periodDate);
        }
    }
}
