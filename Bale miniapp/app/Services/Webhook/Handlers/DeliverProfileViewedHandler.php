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

/**
 * Someone viewed the member’s single profile (contract 6.9.0).
 * Anonymous copy — unlock in Mini App reveals who. Deep-links to views inbox.
 */
class DeliverProfileViewedHandler implements MemberEventHandlerInterface
{
    public function __construct(
        private readonly TelegramMessengerInterface $telegram,
        private readonly TelegramKeyboardBuilder $keyboard,
        private readonly MiniAppUrlBuilder $miniAppUrls,
        private readonly WebhookLogger $logger,
    ) {}

    public function supports(MemberEventType $eventType): bool
    {
        return $eventType === MemberEventType::ProfileViewed;
    }

    public function deliver(IntegrationWebhookPayload $payload): void
    {
        $profileViewId = (int) ($payload->data['profile_view_id'] ?? 0);

        $this->logger->info('profile_viewed_deliver', [
            'event_id' => $payload->eventId,
            'external_user_id' => $payload->externalUserId,
            'profile_view_id' => $profileViewId > 0 ? $profileViewId : null,
        ]);

        $text = BotMessages::profileViewed();

        $buttons = [[
            $this->keyboard->webAppInlineButton(
                BotMessages::viewProfileViewsButton(),
                $this->miniAppUrls->buildProfileViews(),
            ),
        ]];

        $this->telegram->sendMessage(
            $payload->externalUserId,
            $text,
            ['reply_markup' => $this->keyboard->inlineKeyboard($buttons)],
        );
    }
}
