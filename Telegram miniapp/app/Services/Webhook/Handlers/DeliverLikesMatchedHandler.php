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
 * Mutual like completed (contract 5.11.0). Core emits LikesMatched only to the
 * receiver of the second like — not LikedYou. Deliver three Telegram messages
 * and deep-link the third into the DirectChat session.
 */
class DeliverLikesMatchedHandler implements MemberEventHandlerInterface
{
    public function __construct(
        private readonly TelegramMessengerInterface $telegram,
        private readonly TelegramKeyboardBuilder $keyboard,
        private readonly MiniAppUrlBuilder $miniAppUrls,
        private readonly WebhookLogger $logger,
    ) {}

    public function supports(MemberEventType $eventType): bool
    {
        return $eventType === MemberEventType::LikesMatched;
    }

    public function deliver(IntegrationWebhookPayload $payload): void
    {
        $likeId = (int) ($payload->data['like_id'] ?? 0);
        $sessionId = (int) ($payload->data['chat_session_id'] ?? 0);
        $fromDisplayName = trim((string) ($payload->data['from_display_name'] ?? ''));
        $name = $fromDisplayName !== '' ? $fromDisplayName : BotMessages::defaultLikeSenderName();

        $this->logger->info('likes_matched_deliver', [
            'event_id' => $payload->eventId,
            'external_user_id' => $payload->externalUserId,
            'like_id' => $likeId > 0 ? $likeId : null,
            'session_id' => $sessionId > 0 ? $sessionId : null,
        ]);

        $chatId = $payload->externalUserId;

        $this->telegram->sendMessage($chatId, BotMessages::likesMatchedEmojiParty());
        $this->telegram->sendMessage($chatId, BotMessages::likesMatchedEmojiHearts());

        $buttons = [[
            $sessionId > 0
                ? $this->keyboard->webAppInlineButton(BotMessages::startChatButton(), $this->miniAppUrls->buildChat($sessionId))
                : $this->keyboard->webAppInlineButton(BotMessages::openMiniAppButton(), $this->miniAppUrls->build()),
        ]];

        $this->telegram->sendMessage(
            $chatId,
            BotMessages::likesMatched($name),
            ['reply_markup' => $this->keyboard->inlineKeyboard($buttons)],
        );
    }
}
