<?php

namespace Tests\Unit;

use App\Support\ReferralShareUrlNormalizer;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ReferralShareUrlNormalizerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'telegram.bot_username' => 'XD_AppBot',
            'telegram.miniapp_short_name' => 'miniapp',
        ]);
    }

    #[Test]
    public function it_fixes_bare_query_miniapp_links(): void
    {
        $fixed = ReferralShareUrlNormalizer::normalize(
            't.me/something/miniapp?DVRVWVW7',
            'DVRVWVW7',
        );

        $this->assertSame(
            'https://t.me/XD_AppBot/miniapp?startapp=ref_DVRVWVW7',
            $fixed,
        );
    }

    #[Test]
    public function it_replaces_placeholder_bot_username(): void
    {
        $fixed = ReferralShareUrlNormalizer::normalize(
            'https://t.me/something/miniapp?startapp=ref_DVRVWVW7',
            'DVRVWVW7',
        );

        $this->assertSame(
            'https://t.me/XD_AppBot/miniapp?startapp=ref_DVRVWVW7',
            $fixed,
        );
    }

    #[Test]
    public function it_adds_ref_prefix_to_startapp(): void
    {
        $fixed = ReferralShareUrlNormalizer::normalize(
            'https://t.me/something/miniapp?startapp=DVRVWVW7',
            'DVRVWVW7',
        );

        $this->assertSame(
            'https://t.me/XD_AppBot/miniapp?startapp=ref_DVRVWVW7',
            $fixed,
        );
    }

    #[Test]
    public function it_normalizes_bot_start_links(): void
    {
        $fixed = ReferralShareUrlNormalizer::normalize(
            'https://t.me/something?start=ABC123',
            'ABC123',
        );

        $this->assertSame('https://t.me/XD_AppBot/miniapp?startapp=ref_ABC123', $fixed);
    }

    #[Test]
    public function it_builds_default_when_url_missing(): void
    {
        $this->assertSame(
            'https://t.me/XD_AppBot/miniapp?startapp=ref_ABC123',
            ReferralShareUrlNormalizer::normalize(null, 'ABC123'),
        );
    }

    #[Test]
    public function it_replaces_web_invite_urls_with_miniapp_link(): void
    {
        $fixed = ReferralShareUrlNormalizer::normalize(
            'http://localhost:8093/invite/ABC123',
            'ABC123',
        );

        $this->assertSame(
            'https://t.me/XD_AppBot/miniapp?startapp=ref_ABC123',
            $fixed,
        );
    }

    #[Test]
    public function it_preserves_web_key_in_normalize_map(): void
    {
        $web = 'https://app.example/invite/ABC123';
        $mapped = ReferralShareUrlNormalizer::normalizeMap([
            'Web' => $web,
            'Telegram' => '',
        ], 'ABC123');

        $this->assertSame($web, $mapped['Web']);
        $this->assertSame(
            'https://t.me/XD_AppBot/miniapp?startapp=ref_ABC123',
            $mapped['Telegram'],
        );
    }
}
