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
 * Someone liked the member. Deep-links to likes inbox;
 * unlock still gates full photo clarity / further profile actions.
 */
class DeliverLikedYouHandler implements MemberEventHandlerInterface
{
    public function __construct(
        private readonly TelegramMessengerInterface $telegram,
        private readonly TelegramKeyboardBuilder $keyboard,
        private readonly MiniAppUrlBuilder $miniAppUrls,
        private readonly WebhookLogger $logger,
    ) {}

    public function supports(MemberEventType $eventType): bool
    {
        return $eventType === MemberEventType::LikedYou;
    }

    public function deliver(IntegrationWebhookPayload $payload): void
    {
        $likeId = (int) ($payload->data['like_id'] ?? 0);

        $this->logger->info('liked_you_deliver', [
            'event_id' => $payload->eventId,
            'external_user_id' => $payload->externalUserId,
            'like_id' => $likeId > 0 ? $likeId : null,
        ]);

        $text = BotMessages::likedYou();

        $buttons = [[
            $this->keyboard->webAppInlineButton(
                BotMessages::viewLikesButton(),
                $this->miniAppUrls->buildLikes(),
            ),
        ]];

        $this->telegram->sendMessage(
            $payload->externalUserId,
            $text,
            ['reply_markup' => $this->keyboard->inlineKeyboard($buttons)],
        );
    }
}
