<?php

namespace App\Services\Webhook\Handlers;

use App\Contracts\Telegram\TelegramMessengerInterface;
use App\Contracts\Webhook\MemberEventHandlerInterface;
use App\DTO\Integration\IntegrationWebhookPayload;
use App\Enums\MemberEventType;
use App\Services\Telegram\BotMessages;

class DeliverReferralMilestoneReachedHandler implements MemberEventHandlerInterface
{
    public function __construct(
        private readonly TelegramMessengerInterface $telegram,
    ) {}

    public function supports(MemberEventType $eventType): bool
    {
        return $eventType === MemberEventType::ReferralMilestoneReached;
    }

    public function deliver(IntegrationWebhookPayload $payload): void
    {
        $planCode = (string) ($payload->data['plan_code'] ?? $payload->data['milestone_key'] ?? 'pro');
        $ctaKey = isset($payload->data['cta_key']) && is_string($payload->data['cta_key'])
            ? $payload->data['cta_key']
            : null;
        $nextRaw = $payload->data['next_milestone'] ?? null;
        $nextMilestone = is_array($nextRaw) ? $nextRaw : null;

        $this->telegram->sendMessage(
            $payload->externalUserId,
            BotMessages::referralMilestoneReached($planCode, $ctaKey, $nextMilestone),
        );
    }
}
