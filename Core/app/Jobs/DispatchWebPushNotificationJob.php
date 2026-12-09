<?php

namespace App\Jobs;

use App\Enums\ActionQueue;
use App\Models\MemberNotification;
use App\Models\User;
use App\Services\Notification\WebPushService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class DispatchWebPushNotificationJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $notificationId,
        public readonly int $userId,
    ) {
        $this->onQueue(ActionQueue::IntegrationWebhookDispatch->value);
    }

    public function handle(WebPushService $webPush): void
    {
        $notification = MemberNotification::query()->find($this->notificationId);
        $user = User::query()->find($this->userId);

        if (! $notification || ! $user) {
            return;
        }

        $webPush->dispatchForNotification($notification, $user);
    }
}
