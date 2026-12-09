<?php

namespace App\Services\Webhook\Handlers;

use App\Contracts\Telegram\TelegramMessengerInterface;
use App\Contracts\Webhook\MemberEventHandlerInterface;
use App\DTO\Integration\IntegrationWebhookPayload;
use App\Enums\MemberEventType;
use App\Services\Telegram\BotMessages;
use App\Services\Webhook\WebhookLogger;

/**
 * Contract 6.1.0 — deliver admin panel login OTP to the exact Telegram chat id.
 * Never log the OTP code.
 */
class DeliverAdminLoginOtpHandler implements MemberEventHandlerInterface
{
    public function __construct(
        private readonly TelegramMessengerInterface $telegram,
        private readonly WebhookLogger $logger,
    ) {}

    public function supports(MemberEventType $eventType): bool
    {
        return $eventType === MemberEventType::AdminLoginOtp;
    }

    public function deliver(IntegrationWebhookPayload $payload): void
    {
        $code = trim((string) ($payload->data['code'] ?? ''));
        $expiresAt = (string) ($payload->data['expires_at'] ?? '');

        $this->logger->info('admin_login_otp_deliver', [
            'event_id' => $payload->eventId,
            'external_user_id' => $payload->externalUserId,
            'has_code' => $code !== '',
            'expires_at' => $expiresAt !== '' ? $expiresAt : null,
        ]);

        if ($code === '') {
            return;
        }

        $this->telegram->sendMessage(
            $payload->externalUserId,
            BotMessages::adminLoginOtp($code, $expiresAt !== '' ? $expiresAt : null),
        );
    }
}
