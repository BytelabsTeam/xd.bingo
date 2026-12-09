<?php

namespace App\Jobs;

use App\DTO\Integration\IntegrationWebhookPayload;
use App\Services\Webhook\CoreEventRouter;
use App\Services\Webhook\WebhookLogger;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class DeliverTelegramNotificationJob implements ShouldQueue
{
    use Queueable;

    /** @param  array<string, mixed>  $payload */
    public function __construct(
        public array $payload,
    ) {}

    public function handle(CoreEventRouter $router, WebhookLogger $logger): void
    {
        $eventType = (string) ($this->payload['event_type'] ?? 'unknown');
        $eventId = (string) ($this->payload['event_id'] ?? 'unknown');
        $externalUserId = (string) ($this->payload['external_user_id'] ?? 'unknown');

        $logger->info('delivery_started', [
            'event_id' => $eventId,
            'event_type' => $eventType,
            'external_user_id' => $externalUserId,
        ]);

        try {
            $router->route(IntegrationWebhookPayload::fromArray($this->payload));
        } catch (Throwable $exception) {
            $logger->error('delivery_handler_failed', $exception, [
                'event_id' => $eventId,
                'event_type' => $eventType,
                'external_user_id' => $externalUserId,
            ]);

            throw $exception;
        }

        $logger->info('delivery_completed', [
            'event_id' => $eventId,
            'event_type' => $eventType,
            'external_user_id' => $externalUserId,
        ]);
    }
}
