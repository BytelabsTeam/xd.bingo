<?php

namespace App\Services\Webhook\Handlers;

use App\Contracts\Core\ProfileClientInterface;
use App\Contracts\Telegram\TelegramMessengerInterface;
use App\Contracts\Webhook\MemberEventHandlerInterface;
use App\DTO\Integration\IntegrationWebhookPayload;
use App\Enums\MemberEventType;
use App\Services\Telegram\BotMessages;
use App\Services\Telegram\ChatRequestNotificationService;
use App\Services\Telegram\MiniAppUrlBuilder;
use App\Services\Telegram\TelegramKeyboardBuilder;

class DeliverChatRequestReceivedHandler implements MemberEventHandlerInterface
{
    public function __construct(
        private readonly TelegramMessengerInterface $telegram,
        private readonly TelegramKeyboardBuilder $keyboard,
        private readonly MiniAppUrlBuilder $miniAppUrls,
        private readonly ProfileClientInterface $profile,
        private readonly ChatRequestNotificationService $notifications,
    ) {}

    public function supports(MemberEventType $eventType): bool
    {
        return $eventType === MemberEventType::ChatRequestReceived;
    }

    public function deliver(IntegrationWebhookPayload $payload): void
    {
        $requestId = (int) ($payload->data['request_id'] ?? 0);
        $fromUserId = (int) ($payload->data['from_user_id'] ?? 0);
        $senderName = $this->resolveSenderName($payload->externalUserId, $fromUserId);

        $text = BotMessages::chatRequestReceived($senderName);

        // Accept / reject now happen inside the Mini App profile page; the bot
        // only surfaces a notification with a deep link to that profile.
        $buttons = [[
            $this->keyboard->webAppInlineButton(
                BotMessages::viewProfileButton(),
                $this->miniAppUrls->buildRequest($requestId),
            ),
        ]];

        $result = $this->telegram->sendMessage(
            $payload->externalUserId,
            $text,
            ['reply_markup' => $this->keyboard->inlineKeyboard($buttons)],
        );

        $messageId = ChatRequestNotificationService::extractMessageId($result);

        if ($messageId > 0) {
            $this->notifications->remember($payload->externalUserId, $requestId, $messageId);
        }
    }

    private function resolveSenderName(string $externalUserId, int $fromUserId): string
    {
        if ($fromUserId <= 0) {
            return BotMessages::defaultUserName();
        }

        try {
            $profile = $this->profile->getPublicProfile($externalUserId, $fromUserId);
            $name = trim((string) ($profile['display_name'] ?? ''));

            return $name !== '' ? $name : BotMessages::defaultUserName();
        } catch (\Throwable) {
            return BotMessages::defaultUserName();
        }
    }
}
