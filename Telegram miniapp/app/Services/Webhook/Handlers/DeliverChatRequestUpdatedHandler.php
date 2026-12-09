<?php

namespace App\Services\Webhook\Handlers;

use App\Contracts\Telegram\TelegramMessengerInterface;
use App\Contracts\Webhook\MemberEventHandlerInterface;
use App\DTO\Integration\IntegrationWebhookPayload;
use App\Enums\MemberEventType;
use App\Services\Telegram\BotMessages;
use App\Services\Telegram\MiniAppUrlBuilder;
use App\Services\Telegram\TelegramKeyboardBuilder;

/**
 * Notifies the request initiator of the outcome. On accept it deep links them
 * straight into the new DM thread inside the Mini App (chat is no longer
 * activated inside the bot).
 */
class DeliverChatRequestUpdatedHandler implements MemberEventHandlerInterface
{
    public function __construct(
        private readonly TelegramMessengerInterface $telegram,
        private readonly TelegramKeyboardBuilder $keyboard,
        private readonly MiniAppUrlBuilder $miniAppUrls,
    ) {}

    public function supports(MemberEventType $eventType): bool
    {
        return $eventType === MemberEventType::ChatRequestUpdated;
    }

    public function deliver(IntegrationWebhookPayload $payload): void
    {
        $status = strtolower((string) ($payload->data['status'] ?? ''));
        $sessionId = (int) ($payload->data['chat_session_id'] ?? 0);

        if ($status === 'accepted') {
            $url = $sessionId > 0 ? $this->miniAppUrls->buildChat($sessionId) : $this->miniAppUrls->build();
            $this->telegram->sendMessage(
                $payload->externalUserId,
                BotMessages::chatRequestAccepted(),
                ['reply_markup' => $this->keyboard->inlineKeyboard([[
                    $this->keyboard->webAppInlineButton(BotMessages::startChatButton(), $url),
                ]])],
            );

            return;
        }

        $message = BotMessages::chatRequestStatus($status);

        $this->telegram->sendMessage($payload->externalUserId, $message);
    }
}
