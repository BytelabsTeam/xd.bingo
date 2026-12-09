<?php

namespace App\Services\Webhook\Handlers;

use App\Contracts\Telegram\TelegramMessengerInterface;
use App\Contracts\Webhook\MemberEventHandlerInterface;
use App\DTO\Integration\IntegrationWebhookPayload;
use App\Enums\MemberEventType;
use App\Services\Telegram\BotMessages;

class DeliverProfileRevealedHandler implements MemberEventHandlerInterface
{
    public function __construct(
        private readonly TelegramMessengerInterface $telegram,
    ) {}

    public function supports(MemberEventType $eventType): bool
    {
        return $eventType === MemberEventType::ProfileRevealed;
    }

    public function deliver(IntegrationWebhookPayload $payload): void
    {
        $this->telegram->sendMessage(
            $payload->externalUserId,
            BotMessages::profileRevealed(),
        );
    }
}
