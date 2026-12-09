<?php

namespace Tests\Unit;

use App\Services\Telegram\BotMenuBuilder;
use App\Services\Telegram\MiniAppUrlBuilder;
use App\Services\Telegram\TelegramKeyboardBuilder;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class BotMenuBuilderTest extends TestCase
{
    private BotMenuBuilder $builder;

    protected function setUp(): void
    {
        parent::setUp();

        $this->builder = new BotMenuBuilder(
            new TelegramKeyboardBuilder,
            new MiniAppUrlBuilder,
        );
    }

    #[Test]
    public function it_builds_open_app_inline_button_with_miniapp_url(): void
    {
        $markup = $this->builder->buildOpenAppButton();
        $inline = $markup['reply_markup']['inline_keyboard'] ?? [];

        $this->assertCount(1, $inline);
        $button = $inline[0][0];

        $this->assertArrayHasKey('web_app', $button);
        $this->assertNotEmpty($button['web_app']['url']);
        $this->assertStringContainsString('stranger-chat', $button['web_app']['url']);
    }

    #[Test]
    public function it_builds_welcome_buttons_with_find_someone_web_app(): void
    {
        $markup = $this->builder->buildWelcomeButtons();
        $inline = $markup['reply_markup']['inline_keyboard'] ?? [];

        $this->assertCount(2, $inline);
        $this->assertSame('Find Someone', $inline[0][0]['text'] ?? null);
        $this->assertArrayHasKey('web_app', $inline[0][0]);
        $this->assertSame('support:begin', $inline[1][0]['callback_data'] ?? null);
    }

    #[Test]
    public function it_builds_incomplete_welcome_with_only_miniapp_button(): void
    {
        $markup = $this->builder->buildWelcomeButtons(onboardingIncomplete: true);
        $inline = $markup['reply_markup']['inline_keyboard'] ?? [];

        $this->assertCount(1, $inline);
        $this->assertSame('Find Someone', $inline[0][0]['text'] ?? null);
        $this->assertArrayHasKey('web_app', $inline[0][0]);
        $this->assertArrayNotHasKey('callback_data', $inline[0][0]);
    }

    #[Test]
    public function it_builds_onboarding_gate_buttons_with_bot_and_miniapp(): void
    {
        $markup = $this->builder->buildOnboardingGateButtons();
        $inline = $markup['reply_markup']['inline_keyboard'] ?? [];

        $this->assertSame('bp:ob:start', $inline[0][0]['callback_data'] ?? null);
        $this->assertArrayHasKey('web_app', $inline[1][0]);
    }

    #[Test]
    public function it_builds_preview_reply_keyboard_with_feature_buttons(): void
    {
        $markup = $this->builder->buildPreviewMainMenu();
        $keyboard = $markup['reply_markup']['keyboard'] ?? [];

        $this->assertSame('🔮 به یه ناشناس وصلم کن', $keyboard[0][0]['text'] ?? null);
        $this->assertSame('🔍 جستجو', $keyboard[1][0]['text'] ?? null);
        $this->assertArrayHasKey('web_app', $keyboard[4][0] ?? []);
        $this->assertFalse($markup['reply_markup']['is_persistent'] ?? true);
    }

    #[Test]
    public function it_builds_remove_reply_keyboard_markup(): void
    {
        $markup = $this->builder->buildRemoveReplyKeyboard();

        $this->assertTrue($markup['reply_markup']['remove_keyboard'] ?? false);
    }
}
