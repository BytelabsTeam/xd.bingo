<?php

namespace App\Services\Webhook\Handlers;

use App\Contracts\Telegram\TelegramMessengerInterface;
use App\Contracts\Webhook\MemberEventHandlerInterface;
use App\DTO\Integration\IntegrationWebhookPayload;
use App\Enums\MemberEventType;
use App\Services\Telegram\BotMessages;

class DeliverReferralQualifiedHandler implements MemberEventHandlerInterface
{
    public function __construct(
        private readonly TelegramMessengerInterface $telegram,
    ) {}

    public function supports(MemberEventType $eventType): bool
    {
        return $eventType === MemberEventType::ReferralQualified;
    }

    public function deliver(IntegrationWebhookPayload $payload): void
    {
        $qualifiedCount = max(0, (int) ($payload->data['qualified_count'] ?? 0));
        $nextRaw = $payload->data['next_milestone'] ?? null;
        $nextMilestone = is_array($nextRaw) ? $nextRaw : null;

        $this->telegram->sendMessage(
            $payload->externalUserId,
            BotMessages::referralQualified($qualifiedCount, $nextMilestone),
        );
    }
}
