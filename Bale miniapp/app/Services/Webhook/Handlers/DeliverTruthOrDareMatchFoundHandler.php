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

class DeliverTruthOrDareMatchFoundHandler implements MemberEventHandlerInterface
{
    public function __construct(
        private readonly TelegramMessengerInterface $telegram,
        private readonly TelegramKeyboardBuilder $keyboard,
        private readonly MiniAppUrlBuilder $miniAppUrls,
        private readonly WebhookLogger $logger,
    ) {}

    public function supports(MemberEventType $eventType): bool
    {
        return $eventType === MemberEventType::TruthOrDareMatchFound;
    }

    public function deliver(IntegrationWebhookPayload $payload): void
    {
        $sessionId = (int) ($payload->data['session_id'] ?? 0);

        $this->logger->info('truth_or_dare_match_found_deliver', [
            'event_id' => $payload->eventId,
            'external_user_id' => $payload->externalUserId,
            'session_id' => $sessionId,
        ]);

        $text = BotMessages::truthOrDareMatchFound();

        $buttons = [[
            $sessionId > 0
                ? $this->keyboard->webAppInlineButton(BotMessages::startChatButton(), $this->miniAppUrls->buildChat($sessionId))
                : $this->keyboard->webAppInlineButton(BotMessages::openMiniAppButton(), $this->miniAppUrls->build()),
        ]];

        $this->telegram->sendMessage(
            $payload->externalUserId,
            $text,
            ['reply_markup' => $this->keyboard->inlineKeyboard($buttons)],
        );
    }
}
