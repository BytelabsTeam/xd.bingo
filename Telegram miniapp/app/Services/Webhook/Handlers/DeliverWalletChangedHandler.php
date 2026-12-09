<?php

namespace App\Services\Webhook\Handlers;

use App\Contracts\Webhook\MemberEventHandlerInterface;
use App\DTO\Integration\IntegrationWebhookPayload;
use App\Enums\MemberEventType;

/**
 * WalletBalanceChanged is retired under Core plans billing.
 * Keep supports() so the event is swallowed without delivery.
 */
class DeliverWalletChangedHandler implements MemberEventHandlerInterface
{
    public function supports(MemberEventType $eventType): bool
    {
        return $eventType === MemberEventType::WalletBalanceChanged;
    }

    public function deliver(IntegrationWebhookPayload $payload): void
    {
        // no-op — wallet balance notifications retired
    }
}
