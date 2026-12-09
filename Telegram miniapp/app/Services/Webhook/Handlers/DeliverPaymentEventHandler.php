<?php

namespace App\Services\Webhook\Handlers;

use App\Contracts\Telegram\TelegramMessengerInterface;
use App\Contracts\Webhook\MemberEventHandlerInterface;
use App\DTO\Integration\IntegrationWebhookPayload;
use App\Enums\MemberEventType;
use App\Services\Payment\PaymentAdminNotifier;
use App\Services\Payment\PaymentMessages;

class DeliverPaymentEventHandler implements MemberEventHandlerInterface
{
    public function __construct(
        private readonly TelegramMessengerInterface $telegram,
        private readonly PaymentAdminNotifier $admins,
    ) {}

    public function supports(MemberEventType $eventType): bool
    {
        return $eventType === MemberEventType::PaymentInitiated
            || $eventType === MemberEventType::PaymentCompleted;
    }

    public function deliver(IntegrationWebhookPayload $payload): void
    {
        // Only notify on successful payment; ignore PaymentInitiated noise.
        if ($payload->eventType !== MemberEventType::PaymentCompleted) {
            return;
        }

        $data = $payload->data;
        $context = [
            ...$data,
            'external_user_id' => $payload->externalUserId,
            'telegram_chat_id' => $data['telegram_chat_id'] ?? $payload->externalUserId,
            'chat_id' => $payload->externalUserId,
        ];

        $this->telegram->sendMessage(
            $payload->externalUserId,
            PaymentMessages::userCompleted($context),
        );

        $this->admins->notifyAll($context, '✅ پرداخت موفق');
    }
}
