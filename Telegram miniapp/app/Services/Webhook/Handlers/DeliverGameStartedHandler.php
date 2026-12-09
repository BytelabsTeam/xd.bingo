<?php

namespace App\Services\Webhook\Handlers;

use App\Contracts\Telegram\TelegramMessengerInterface;
use App\Contracts\Webhook\MemberEventHandlerInterface;
use App\DTO\Integration\IntegrationWebhookPayload;
use App\Enums\MemberEventType;
use App\Services\Telegram\BotMessages;
use App\Services\Telegram\MiniAppUrlBuilder;
use App\Services\Telegram\TelegramKeyboardBuilder;
use App\Services\Webhook\WebhookLogger;

class DeliverGameStartedHandler implements MemberEventHandlerInterface
{
    public function __construct(
        private readonly TelegramMessengerInterface $telegram,
        private readonly TelegramKeyboardBuilder $keyboard,
        private readonly MiniAppUrlBuilder $miniAppUrls,
        private readonly WebhookLogger $logger,
    ) {}

    public function supports(MemberEventType $eventType): bool
    {
        return $eventType === MemberEventType::GameStarted;
    }

    public function deliver(IntegrationWebhookPayload $payload): void
    {
        $sessionId = (int) ($payload->data['session_id'] ?? 0);

        $this->logger->info('game_started_deliver', [
            'event_id' => $payload->eventId,
            'external_user_id' => $payload->externalUserId,
            'session_id' => $sessionId,
        ]);

        $text = BotMessages::gameStarted();

        $buttons = [[
            $sessionId > 0
                ? $this->keyboard->webAppInlineButton(BotMessages::openChatButton(), $this->miniAppUrls->buildChat($sessionId))
                : $this->keyboard->webAppInlineButton(BotMessages::openMiniAppButton(), $this->miniAppUrls->build()),
        ]];

        $this->telegram->sendMessage(
            $payload->externalUserId,
            $text,
            ['reply_markup' => $this->keyboard->inlineKeyboard($buttons)],
        );
    }
}
