<?php

namespace App\Services\Webhook\Handlers;

use App\Contracts\Webhook\MemberEventHandlerInterface;
use App\DTO\Integration\IntegrationWebhookPayload;
use App\Enums\MemberEventType;
use App\Services\Support\SupportTicketService;
use App\Services\Webhook\WebhookLogger;

class DeliverSupportUserMessageHandler implements MemberEventHandlerInterface
{
    public function __construct(
        private readonly SupportTicketService $support,
        private readonly WebhookLogger $logger,
    ) {}

    public function supports(MemberEventType $eventType): bool
    {
        return $eventType === MemberEventType::SupportUserMessageReceived;
    }

    public function deliver(IntegrationWebhookPayload $payload): void
    {
        $this->logger->info('support_user_message_deliver', [
            'event_id' => $payload->eventId,
            'external_user_id' => $payload->externalUserId,
        ]);

        $this->support->notifyAdminsOfUserMessage($payload->externalUserId, $payload->data);
    }
}
