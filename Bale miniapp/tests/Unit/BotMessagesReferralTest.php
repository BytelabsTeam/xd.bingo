<?php

namespace Tests\Unit;

use App\Services\Telegram\BotMessages;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class BotMessagesReferralTest extends TestCase
{
    #[Test]
    public function it_builds_qualified_progress_copy(): void
    {
        $text = BotMessages::referralQualified(3, [
            'plan_code' => 'pro',
            'remaining' => 2,
        ]);

        $this->assertStringContainsString('3', $text);
        $this->assertStringContainsString('پرو', $text);
        $this->assertStringNotContainsString('سکه', $text);
    }

    #[Test]
    public function it_builds_qualified_complete_copy(): void
    {
        $text = BotMessages::referralQualified(20, null);

        $this->assertStringContainsString('همه پاداش', $text);
    }

    #[Test]
    public function it_localizes_all_milestone_cta_keys(): void
    {
        $this->assertStringContainsString(
            'پلاس',
            BotMessages::referralMilestoneCta('referral.milestone.cta.next_plus'),
        );
        $this->assertStringContainsString(
            'اولترا',
            BotMessages::referralMilestoneCta('referral.milestone.cta.next_ultra'),
        );
        $this->assertStringContainsString(
            'همه پاداش',
            BotMessages::referralMilestoneCta('referral.milestone.cta.complete'),
        );
    }

    #[Test]
    public function it_maps_plan_labels(): void
    {
        $this->assertSame('پرو', BotMessages::referralPlanLabel('pro'));
        $this->assertSame('پلاس', BotMessages::referralPlanLabel('plus'));
        $this->assertSame('اولترا', BotMessages::referralPlanLabel('ultra'));
    }
}
