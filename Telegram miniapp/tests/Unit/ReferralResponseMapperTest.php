<?php

namespace Tests\Unit;

use App\Services\MiniApp\Referral\ReferralResponseMapper;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ReferralResponseMapperTest extends TestCase
{
    private function mapper(): ReferralResponseMapper
    {
        return new ReferralResponseMapper;
    }

    #[Test]
    public function it_maps_referral_code_with_share_urls(): void
    {
        config([
            'telegram.bot_username' => '',
            'telegram.miniapp_short_name' => 'miniapp',
        ]);

        $mapped = $this->mapper()->mapCode([
            'referral_code' => 'ABC123',
            'share_url' => 'https://t.me/Bot?start=ref_ABC123',
            'share_urls' => [
                'Telegram' => 'https://t.me/Bot?start=ref_ABC123',
                'Web' => 'https://app.test/invite/ABC123',
            ],
            'referral_status' => null,
        ]);

        $this->assertSame('ABC123', $mapped['referral_code']);
        $this->assertSame('https://t.me/Bot?start=ref_ABC123', $mapped['share_url']);
        $this->assertSame('https://t.me/Bot?start=ref_ABC123', $mapped['share_urls']['Telegram']);
        $this->assertSame('https://app.test/invite/ABC123', $mapped['share_urls']['Web']);
        $this->assertNull($mapped['referral_status_label']);
    }

    #[Test]
    public function it_rewrites_broken_miniapp_share_links(): void
    {
        config([
            'telegram.bot_username' => 'XD_AppBot',
            'telegram.miniapp_short_name' => 'miniapp',
        ]);

        $mapped = $this->mapper()->mapCode([
            'referral_code' => 'DVRVWVW7',
            'share_url' => 't.me/something/miniapp?DVRVWVW7',
            'share_urls' => [
                'Telegram' => 'https://t.me/something/miniapp?startapp=ref_DVRVWVW7',
            ],
        ]);

        $this->assertSame(
            'https://t.me/XD_AppBot/miniapp?startapp=ref_DVRVWVW7',
            $mapped['share_url'],
        );
        $this->assertSame(
            'https://t.me/XD_AppBot/miniapp?startapp=ref_DVRVWVW7',
            $mapped['share_urls']['Telegram'],
        );
    }

    #[Test]
    public function it_rebuilds_telegram_link_when_core_only_returns_web_invite(): void
    {
        config([
            'telegram.bot_username' => 'XD_AppBot',
            'telegram.miniapp_short_name' => 'miniapp',
        ]);

        $mapped = $this->mapper()->mapCode([
            'referral_code' => 'UASFECOI',
            'share_url' => 'http://localhost:8093/invite/UASFECOI',
            'share_urls' => [
                'Web' => 'http://localhost:8093/invite/UASFECOI',
            ],
        ]);

        $this->assertSame(
            'https://t.me/XD_AppBot/miniapp?startapp=ref_UASFECOI',
            $mapped['share_url'],
        );
        $this->assertSame(
            'https://t.me/XD_AppBot/miniapp?startapp=ref_UASFECOI',
            $mapped['share_urls']['Telegram'],
        );
        $this->assertSame(
            'http://localhost:8093/invite/UASFECOI',
            $mapped['share_urls']['Web'],
        );
    }

    #[Test]
    public function it_maps_persian_status_labels_for_invites(): void
    {
        $items = $this->mapper()->mapInvites([
            [
                'user_id' => 9,
                'display_name' => 'سارا',
                'status' => 'Rewarded',
                'invited_at' => '2026-01-01T10:00:00Z',
            ],
        ]);

        $this->assertSame('سارا', $items[0]['display_name']);
        $this->assertSame('Rewarded', $items[0]['status']);
        $this->assertSame('پاداش‌دهی‌شده', $items[0]['status_label']);
    }

    #[Test]
    public function it_maps_rewards_summary_milestones(): void
    {
        $summary = $this->mapper()->mapRewardsSummary([
            'qualified_count' => 7,
            'program_started_at' => '2026-10-03T00:00:00+00:00',
            'milestones' => [
                [
                    'milestone_key' => 'pro',
                    'threshold' => 5,
                    'plan_code' => 'pro',
                    'duration' => '1_month',
                    'claimed' => true,
                    'granted' => true,
                    'claimed_at' => '2026-10-03T12:00:00+00:00',
                ],
                [
                    'milestone_key' => 'plus',
                    'threshold' => 10,
                    'plan_code' => 'plus',
                    'duration' => '1_month',
                    'claimed' => false,
                    'granted' => false,
                    'claimed_at' => null,
                ],
            ],
            'next_milestone' => [
                'milestone_key' => 'plus',
                'plan_code' => 'plus',
                'threshold' => 10,
                'remaining' => 3,
            ],
        ]);

        $this->assertSame(7, $summary['qualified_count']);
        $this->assertSame('2026-10-03T00:00:00+00:00', $summary['program_started_at']);
        $this->assertCount(2, $summary['milestones']);
        $this->assertTrue($summary['milestones'][0]['claimed']);
        $this->assertTrue($summary['milestones'][0]['granted']);
        $this->assertSame('plus', $summary['next_milestone']['milestone_key']);
        $this->assertSame(3, $summary['next_milestone']['remaining']);
    }

    #[Test]
    public function it_maps_rewards_summary_with_null_next_milestone_and_defaults(): void
    {
        $summary = $this->mapper()->mapRewardsSummary([
            'qualified_count' => 20,
            'milestones' => 'bad',
            'next_milestone' => null,
        ]);

        $this->assertSame(20, $summary['qualified_count']);
        $this->assertNull($summary['program_started_at']);
        $this->assertSame([], $summary['milestones']);
        $this->assertNull($summary['next_milestone']);
    }

    #[Test]
    public function it_maps_rewards_summary_missing_fields_to_safe_defaults(): void
    {
        $summary = $this->mapper()->mapRewardsSummary([]);

        $this->assertSame(0, $summary['qualified_count']);
        $this->assertNull($summary['program_started_at']);
        $this->assertSame([], $summary['milestones']);
        $this->assertNull($summary['next_milestone']);
    }

    #[Test]
    public function it_skips_non_array_milestone_items(): void
    {
        $summary = $this->mapper()->mapRewardsSummary([
            'qualified_count' => 1,
            'milestones' => [
                'skip-me',
                [
                    'milestone_key' => 'ultra',
                    'threshold' => 20,
                    'plan_code' => 'ultra',
                    'claimed' => false,
                    'granted' => false,
                ],
            ],
        ]);

        $this->assertCount(1, $summary['milestones']);
        $this->assertSame('ultra', $summary['milestones'][0]['milestone_key']);
        $this->assertSame('1_month', $summary['milestones'][0]['duration']);
    }
}
