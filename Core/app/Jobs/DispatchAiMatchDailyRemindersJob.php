<?php

namespace App\Jobs;

use App\Enums\ActionQueue;
use App\Services\AiMatch\AiMatchReminderService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class DispatchAiMatchDailyRemindersJob implements ShouldQueue
{
    use Queueable;

    public function __construct()
    {
        $this->onQueue(ActionQueue::AiMatchDailyReminder->value);
    }

    public function handle(AiMatchReminderService $reminders): void
    {
        if (! $reminders->shouldRunNow()) {
            return;
        }

        if (! $reminders->tryAcquireCoordinatorLock()) {
            return;
        }

        $reminders->dispatchDailyReminders();
    }
}
