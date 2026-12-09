<?php

namespace Tests\Unit\Webhook;

use App\DTO\Integration\IntegrationWebhookPayload;
use App\Enums\MemberEventType;
use App\Enums\Platform;
use App\Services\Telegram\BotMessages;
use App\Services\Webhook\Handlers\DeliverReferralQualifiedHandler;
use Illuminate\Support\Str;
use Tests\Fakes\FakeTelegramMessenger;
use Tests\TestCase;

class DeliverReferralQualifiedHandlerTest extends TestCase
{
    public function test_supports_only_referral_qualified(): void
    {
        $handler = new DeliverReferralQualifiedHandler(new FakeTelegramMessenger);

        $this->assertTrue($handler->supports(MemberEventType::ReferralQualified));
        $this->assertFalse($handler->supports(MemberEventType::ReferralMilestoneReached));
    }

    public function test_sends_progress_message_with_next_milestone(): void
    {
        $bot = new FakeTelegramMessenger;
        $handler = new DeliverReferralQualifiedHandler($bot);

        $handler->deliver($this->payload([
            'referee_id' => 88,
            'qualified_count' => 3,
            'next_milestone' => [
                'milestone_key' => 'pro',
                'plan_code' => 'pro',
                'threshold' => 5,
                'remaining' => 2,
            ],
        ]));

        $this->assertCount(1, $bot->sent);
        $this->assertSame(
            BotMessages::referralQualified(3, [
                'milestone_key' => 'pro',
                'plan_code' => 'pro',
                'threshold' => 5,
                'remaining' => 2,
            ]),
            $bot->sent[0]['text'],
        );
        $this->assertStringContainsString('3', $bot->sent[0]['text']);
        $this->assertStringContainsString('پرو', $bot->sent[0]['text']);
        $this->assertStringNotContainsString('سکه', $bot->sent[0]['text']);
    }

    public function test_sends_complete_message_when_next_milestone_missing(): void
    {
        $bot = new FakeTelegramMessenger;
        $handler = new DeliverReferralQualifiedHandler($bot);

        $handler->deliver($this->payload([
            'qualified_count' => 20,
        ]));

        $this->assertSame(
            BotMessages::referralQualified(20, null),
            $bot->sent[0]['text'],
        );
        $this->assertStringContainsString('همه پاداش', $bot->sent[0]['text']);
    }

    /** @param  array<string, mixed>  $data */
    private function payload(array $data): IntegrationWebhookPayload
    {
        return new IntegrationWebhookPayload(
            eventId: (string) Str::uuid(),
            eventType: MemberEventType::ReferralQualified,
            platform: Platform::Telegram,
            externalUserId: '42',
            occurredAt: now()->toIso8601String(),
            data: $data,
        );
    }
}
