<?php

namespace App\Services\Webhook\Handlers;

use App\Contracts\Telegram\TelegramMessengerInterface;
use App\Contracts\Webhook\MemberEventHandlerInterface;
use App\DTO\Integration\IntegrationWebhookPayload;
use App\Enums\MemberEventType;
use App\Services\Telegram\BotMessages;
use App\Services\Telegram\TelegramKeyboardBuilder;

class DeliverAnonymousMessageHandler implements MemberEventHandlerInterface
{
    public function __construct(
        private readonly TelegramMessengerInterface $telegram,
        private readonly TelegramKeyboardBuilder $keyboard,
    ) {}

    public function supports(MemberEventType $eventType): bool
    {
        return $eventType === MemberEventType::AnonymousMessageReceived;
    }

    public function deliver(IntegrationWebhookPayload $payload): void
    {
        $this->telegram->sendMessage(
            $payload->externalUserId,
            BotMessages::anonymousMessageReceived(),
            [
                'reply_markup' => $this->keyboard->inlineKeyboard([[
                    ['text' => BotMessages::anonymousMessageViewButton(), 'callback_data' => 'al:inbox'],
                ]]),
            ],
        );
    }
}
