<?php

namespace App\Services\Webhook\Handlers;

use App\Contracts\Conversation\ConversationRepositoryInterface;
use App\Contracts\Telegram\TelegramMessengerInterface;
use App\Contracts\Webhook\MemberEventHandlerInterface;
use App\DTO\Integration\IntegrationWebhookPayload;
use App\Enums\MemberEventType;
use App\Services\BotProduct\BotPreviewRegistry;
use App\Services\BotProduct\BotRandomMatchFlow;
use App\Services\Telegram\BotMessages;
use App\Services\Telegram\MiniAppUrlBuilder;
use App\Services\Telegram\TelegramKeyboardBuilder;
use App\Services\Webhook\WebhookLogger;

/**
 * MatchFound push. Preview users enter in-bot ChatActive; everyone else gets
 * a Mini App deep link (legacy notification UX).
 */
class DeliverMatchFoundHandler implements MemberEventHandlerInterface
{
    public function __construct(
        private readonly TelegramMessengerInterface $telegram,
        private readonly TelegramKeyboardBuilder $keyboard,
        private readonly MiniAppUrlBuilder $miniAppUrls,
        private readonly WebhookLogger $logger,
        private readonly BotPreviewRegistry $preview,
        private readonly ConversationRepositoryInterface $conversations,
        private readonly BotRandomMatchFlow $randomMatch,
    ) {}

    public function supports(MemberEventType $eventType): bool
    {
        return $eventType === MemberEventType::MatchFound;
    }

    public function deliver(IntegrationWebhookPayload $payload): void
    {
        $sessionId = (int) ($payload->data['session_id'] ?? 0);

        $this->logger->info('match_found_deliver', [
            'event_id' => $payload->eventId,
            'external_user_id' => $payload->externalUserId,
            'session_id' => $sessionId,
        ]);

        if ($this->preview->isPreview($payload->externalUserId)) {
            $conversation = $this->conversations->firstOrCreate($payload->externalUserId);
            $this->randomMatch->activateChat($conversation, $payload->externalUserId, $sessionId);

            return;
        }

        $text = BotMessages::matchFound();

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
