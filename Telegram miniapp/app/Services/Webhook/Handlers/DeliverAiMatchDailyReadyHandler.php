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

class DeliverAiMatchDailyReadyHandler implements MemberEventHandlerInterface
{
    public function __construct(
        private readonly TelegramMessengerInterface $telegram,
        private readonly TelegramKeyboardBuilder $keyboard,
        private readonly MiniAppUrlBuilder $miniAppUrls,
        private readonly WebhookLogger $logger,
    ) {}

    public function supports(MemberEventType $eventType): bool
    {
        return $eventType === MemberEventType::AiMatchDailyReady;
    }

    public function deliver(IntegrationWebhookPayload $payload): void
    {
        $listSize = (int) ($payload->data['list_size'] ?? 0);
        $firstPeriodFree = (bool) ($payload->data['first_period_free'] ?? false);

        $this->logger->info('ai_match_daily_ready_deliver', [
            'event_id' => $payload->eventId,
            'external_user_id' => $payload->externalUserId,
            'period_id' => $payload->data['period_id'] ?? null,
            'list_size' => $listSize,
            'first_period_free' => $firstPeriodFree,
        ]);

        $text = BotMessages::aiMatchDailyReady($firstPeriodFree);

        $buttons = [[
            $this->keyboard->webAppInlineButton(BotMessages::aiMatchDailyReadyButton(), $this->miniAppUrls->buildSparkles()),
        ]];

        $this->telegram->sendMessage(
            $payload->externalUserId,
            $text,
            ['reply_markup' => $this->keyboard->inlineKeyboard($buttons)],
        );
    }
}
