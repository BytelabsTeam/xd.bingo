<?php

namespace App\Services\Webhook\Handlers;

use App\Contracts\Telegram\TelegramMessengerInterface;
use App\Contracts\Webhook\MemberEventHandlerInterface;
use App\DTO\Integration\IntegrationWebhookPayload;
use App\Enums\MemberEventType;
use App\Services\Telegram\MiniAppUrlBuilder;
use App\Services\Telegram\TelegramKeyboardBuilder;
use App\Services\Webhook\WebhookLogger;

class DeliverOnboardingIncompleteReminderHandler implements MemberEventHandlerInterface
{
    private const FALLBACK_BUTTON = 'باز کردن اپ';

    public function __construct(
        private readonly TelegramMessengerInterface $telegram,
        private readonly TelegramKeyboardBuilder $keyboard,
        private readonly MiniAppUrlBuilder $miniAppUrls,
        private readonly WebhookLogger $logger,
    ) {}

    public function supports(MemberEventType $eventType): bool
    {
        return $eventType === MemberEventType::OnboardingIncompleteReminder;
    }

    public function deliver(IntegrationWebhookPayload $payload): void
    {
        $body = trim((string) ($payload->data['body'] ?? $payload->data['preview'] ?? ''));
        $buttonText = trim((string) ($payload->data['button_text'] ?? ''));
        if ($buttonText === '') {
            $buttonText = self::FALLBACK_BUTTON;
        }

        $this->logger->info('onboarding_incomplete_reminder_deliver', [
            'event_id' => $payload->eventId,
            'external_user_id' => $payload->externalUserId,
            'reminder_index' => $payload->data['reminder_index'] ?? null,
            'max_repeats' => $payload->data['max_repeats'] ?? null,
        ]);

        if ($body === '') {
            return;
        }

        $buttons = [[
            $this->keyboard->webAppInlineButton($buttonText, $this->miniAppUrls->build()),
        ]];

        $this->telegram->sendMessage(
            $payload->externalUserId,
            $body,
            ['reply_markup' => $this->keyboard->inlineKeyboard($buttons)],
        );
    }
}
