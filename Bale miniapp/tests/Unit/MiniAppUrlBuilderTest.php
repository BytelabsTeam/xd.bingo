<?php

namespace Tests\Unit;

use App\Services\Telegram\MiniAppUrlBuilder;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class MiniAppUrlBuilderTest extends TestCase
{
    #[Test]
    public function it_builds_default_miniapp_url_from_app_url(): void
    {
        config(['app.url' => 'https://example.com', 'telegram.miniapp_url' => null]);

        $builder = new MiniAppUrlBuilder;

        $this->assertSame(
            'https://example.com/miniapp/stranger-chat',
            $builder->build(),
        );
    }

    #[Test]
    public function it_appends_path_segment_for_start_screen(): void
    {
        config(['telegram.miniapp_url' => 'https://example.com/miniapp/stranger-chat']);

        $builder = new MiniAppUrlBuilder;

        $this->assertSame(
            'https://example.com/miniapp/stranger-chat/plans',
            $builder->build('plans'),
        );
    }

    #[Test]
    public function it_builds_plans_deep_link_url(): void
    {
        config(['telegram.miniapp_url' => 'https://example.com/miniapp/stranger-chat']);

        $builder = new MiniAppUrlBuilder;

        $this->assertSame(
            'https://example.com/miniapp/stranger-chat/plans',
            $builder->buildPlans(),
        );
    }

    #[Test]
    public function it_builds_request_deep_link_url(): void
    {
        config(['telegram.miniapp_url' => 'https://example.com/miniapp/stranger-chat']);

        $builder = new MiniAppUrlBuilder;

        $this->assertSame(
            'https://example.com/miniapp/stranger-chat/request-42',
            $builder->buildRequest(42),
        );
    }

    #[Test]
    public function it_builds_profile_deep_link_url(): void
    {
        config(['telegram.miniapp_url' => 'https://example.com/miniapp/stranger-chat']);

        $builder = new MiniAppUrlBuilder;

        $this->assertSame(
            'https://example.com/miniapp/stranger-chat/profile-99',
            $builder->buildProfile(99),
        );
    }
}
