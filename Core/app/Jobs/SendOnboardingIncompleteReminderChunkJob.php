<?php

namespace App\Jobs;

use App\Enums\ActionQueue;
use App\Models\User;
use App\Services\Onboarding\OnboardingIncompleteReminderService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendOnboardingIncompleteReminderChunkJob implements ShouldQueue
{
    use Queueable;

    /** @param  list<int>  $userIds */
    public function __construct(
        public readonly array $userIds,
    ) {
        $this->onQueue(ActionQueue::OnboardingIncompleteReminder->value);
    }

    public function handle(OnboardingIncompleteReminderService $reminders): void
    {
        $users = User::query()->whereIn('id', $this->userIds)->get();

        foreach ($users as $user) {
            $reminders->remindUser($user);
        }
    }
}
