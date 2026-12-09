<?php

namespace Tests\Unit\Webhook;

use App\DTO\Integration\IntegrationWebhookPayload;
use App\Enums\MemberEventType;
use App\Enums\Platform;
use App\Services\Telegram\BotMessages;
use App\Services\Webhook\Handlers\DeliverReferralMilestoneReachedHandler;
use Illuminate\Support\Str;
use Tests\Fakes\FakeTelegramMessenger;
use Tests\TestCase;

class DeliverReferralMilestoneReachedHandlerTest extends TestCase
{
    public function test_supports_only_milestone_reached(): void
    {
        $handler = new DeliverReferralMilestoneReachedHandler(new FakeTelegramMessenger);

        $this->assertTrue($handler->supports(MemberEventType::ReferralMilestoneReached));
        $this->assertFalse($handler->supports(MemberEventType::ReferralQualified));
    }

    public function test_sends_next_plus_cta(): void
    {
        $bot = new FakeTelegramMessenger;
        $handler = new DeliverReferralMilestoneReachedHandler($bot);

        $handler->deliver($this->payload([
            'milestone_key' => 'pro',
            'plan_code' => 'pro',
            'threshold' => 5,
            'qualified_count' => 5,
            'duration' => '1_month',
            'subscription_id' => 123,
            'granted' => true,
            'next_milestone' => [
                'milestone_key' => 'plus',
                'plan_code' => 'plus',
                'threshold' => 10,
                'remaining' => 5,
            ],
            'cta_key' => 'referral.milestone.cta.next_plus',
        ]));

        $this->assertCount(1, $bot->sent);
        $this->assertSame(
            BotMessages::referralMilestoneReached(
                'pro',
                'referral.milestone.cta.next_plus',
                [
                    'milestone_key' => 'plus',
                    'plan_code' => 'plus',
                    'threshold' => 10,
                    'remaining' => 5,
                ],
            ),
            $bot->sent[0]['text'],
        );
        $this->assertStringContainsString('پرو', $bot->sent[0]['text']);
        $this->assertStringContainsString('پلاس', $bot->sent[0]['text']);
    }

    public function test_sends_next_ultra_cta(): void
    {
        $bot = new FakeTelegramMessenger;
        $handler = new DeliverReferralMilestoneReachedHandler($bot);

        $handler->deliver($this->payload([
            'plan_code' => 'plus',
            'cta_key' => 'referral.milestone.cta.next_ultra',
        ]));

        $this->assertStringContainsString('اولترا', $bot->sent[0]['text']);
    }

    public function test_sends_complete_cta(): void
    {
        $bot = new FakeTelegramMessenger;
        $handler = new DeliverReferralMilestoneReachedHandler($bot);

        $handler->deliver($this->payload([
            'plan_code' => 'ultra',
            'cta_key' => 'referral.milestone.cta.complete',
            'next_milestone' => null,
        ]));

        $this->assertStringContainsString('همه پاداش', $bot->sent[0]['text']);
    }

    public function test_falls_back_when_cta_key_missing(): void
    {
        $bot = new FakeTelegramMessenger;
        $handler = new DeliverReferralMilestoneReachedHandler($bot);

        $handler->deliver($this->payload([
            'plan_code' => 'pro',
            'next_milestone' => [
                'plan_code' => 'plus',
                'remaining' => 4,
            ],
        ]));

        $this->assertStringContainsString('پرو', $bot->sent[0]['text']);
        $this->assertStringContainsString('پلاس', $bot->sent[0]['text']);
    }

    /** @param  array<string, mixed>  $data */
    private function payload(array $data): IntegrationWebhookPayload
    {
        return new IntegrationWebhookPayload(
            eventId: (string) Str::uuid(),
            eventType: MemberEventType::ReferralMilestoneReached,
            platform: Platform::Telegram,
            externalUserId: '42',
            occurredAt: now()->toIso8601String(),
            data: $data,
        );
    }
}
