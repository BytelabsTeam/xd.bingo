<?php

namespace App\Jobs;

use App\Enums\ActionQueue;
use App\Services\Onboarding\OnboardingIncompleteReminderService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class DispatchOnboardingIncompleteRemindersJob implements ShouldQueue
{
    use Queueable;

    public function __construct()
    {
        $this->onQueue(ActionQueue::OnboardingIncompleteReminder->value);
    }

    public function handle(OnboardingIncompleteReminderService $reminders): void
    {
        if (! $reminders->shouldRunNow()) {
            return;
        }

        if (! $reminders->tryAcquireCoordinatorLock()) {
            return;
        }

        $reminders->dispatchReminders();
    }
}
