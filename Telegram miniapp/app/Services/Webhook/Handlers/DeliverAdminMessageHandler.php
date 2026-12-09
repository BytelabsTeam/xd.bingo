<?php

namespace App\Services\Webhook\Handlers;

use App\Contracts\Telegram\TelegramMessengerInterface;
use App\Contracts\Webhook\MemberEventHandlerInterface;
use App\DTO\Integration\IntegrationWebhookPayload;
use App\Enums\MemberEventType;
use App\Services\Webhook\WebhookLogger;

class DeliverAdminMessageHandler implements MemberEventHandlerInterface
{
    private const CAPTION_MAX = 1024;

    public function __construct(
        private readonly TelegramMessengerInterface $telegram,
        private readonly WebhookLogger $logger,
    ) {}

    public function supports(MemberEventType $eventType): bool
    {
        return $eventType === MemberEventType::AdminMessage;
    }

    public function deliver(IntegrationWebhookPayload $payload): void
    {
        $body = trim((string) ($payload->data['body'] ?? ''));
        $mediaKind = (string) ($payload->data['media_kind'] ?? '');
        $mediaUrl = (string) ($payload->data['media_url'] ?? '');

        $this->logger->info('admin_message_deliver', [
            'event_id' => $payload->eventId,
            'external_user_id' => $payload->externalUserId,
            'broadcast_id' => $payload->data['broadcast_id'] ?? null,
            'has_media' => $mediaUrl !== '',
            'media_kind' => $mediaKind !== '' ? $mediaKind : null,
        ]);

        if ($mediaUrl !== '' && strcasecmp($mediaKind, 'Video') === 0) {
            $params = [];
            if ($body !== '') {
                $params['caption'] = mb_substr($body, 0, self::CAPTION_MAX);
            }
            $this->telegram->sendVideo($payload->externalUserId, $mediaUrl, $params);

            return;
        }

        if ($mediaUrl !== '') {
            $params = [];
            if ($body !== '') {
                $params['caption'] = mb_substr($body, 0, self::CAPTION_MAX);
            }
            $this->telegram->sendPhoto($payload->externalUserId, $mediaUrl, $params);

            return;
        }

        if ($body === '') {
            return;
        }

        $this->telegram->sendMessage($payload->externalUserId, $body);
    }
}
