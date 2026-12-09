<?php

namespace App\Services\Webhook;

use App\DTO\Integration\IntegrationWebhookPayload;
use App\Enums\Platform;
use App\Contracts\Webhook\MemberEventHandlerInterface;

class CoreEventRouter
{
    /** @param  iterable<MemberEventHandlerInterface>  $handlers  */
    public function __construct(
        private readonly iterable $handlers,
        private readonly WebhookLogger $logger,
    ) {}

    public function route(IntegrationWebhookPayload $payload): void
    {
        if ($payload->platform !== Platform::Telegram) {
            $this->logger->info('router_skipped_platform', [
                'event_id' => $payload->eventId,
                'platform' => $payload->platform->value,
            ]);

            return;
        }

        foreach ($this->handlers as $handler) {
            if ($handler->supports($payload->eventType)) {
                $this->logger->info('handler_matched', [
                    'event_id' => $payload->eventId,
                    'event_type' => $payload->eventType->value,
                    'handler' => $handler::class,
                ]);

                $handler->deliver($payload);

                return;
            }
        }

        $this->logger->warning('no_handler', [
            'event_id' => $payload->eventId,
            'event_type' => $payload->eventType->value,
            'external_user_id' => $payload->externalUserId,
        ]);
    }
}
