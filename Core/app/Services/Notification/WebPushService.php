<?php

namespace App\Services\Notification;

use App\Models\MemberNotification;
use App\Models\PushSubscription;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

class WebPushService
{
    public function enabled(): bool
    {
        return (bool) config('nahsenas.web_push.enabled')
            && config('nahsenas.web_push.vapid_public_key')
            && config('nahsenas.web_push.vapid_private_key');
    }

    public function dispatchForNotification(MemberNotification $notification, User $user): void
    {
        if (! $this->enabled()) {
            return;
        }

        $subscriptions = PushSubscription::query()
            ->where('user_id', $user->id)
            ->get();

        if ($subscriptions->isEmpty()) {
            return;
        }

        $payload = json_encode([
            'title' => config('app.name', 'Nahsenas'),
            'body' => $this->notificationBody($notification),
            'url' => '/notifications',
            'notification_id' => $notification->id,
        ], JSON_THROW_ON_ERROR);

        $webPush = $this->client();

        foreach ($subscriptions as $row) {
            $webPush->queueNotification(
                Subscription::create([
                    'endpoint' => $row->endpoint,
                    'keys' => [
                        'p256dh' => $row->p256dh,
                        'auth' => $row->auth,
                    ],
                ]),
                $payload,
            );
        }

        foreach ($webPush->flush() as $report) {
            if ($report->isSuccess()) {
                continue;
            }

            $endpoint = $report->getRequest()?->getUri()?->__toString();
            if ($endpoint) {
                PushSubscription::query()->where('endpoint', $endpoint)->delete();
            }

            Log::warning('web_push_delivery_failed', [
                'reason' => $report->getReason(),
            ]);
        }
    }

    private function client(): WebPush
    {
        return new WebPush([
            'VAPID' => [
                'subject' => config('nahsenas.web_push.vapid_subject'),
                'publicKey' => config('nahsenas.web_push.vapid_public_key'),
                'privateKey' => config('nahsenas.web_push.vapid_private_key'),
            ],
        ]);
    }

    private function notificationBody(MemberNotification $notification): string
    {
        $payload = $notification->payload ?? [];

        if (is_string($payload['preview'] ?? null)) {
            return $payload['preview'];
        }

        return $notification->event_type->value;
    }
}
