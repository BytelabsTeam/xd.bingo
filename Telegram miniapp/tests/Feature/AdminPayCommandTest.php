<?php

namespace Tests\Feature;

use App\Contracts\Telegram\TelegramMessengerInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\IntegrationTestHelpers;
use Tests\Fakes\FakeTelegramMessenger;
use Tests\TestCase;

class AdminPayCommandTest extends TestCase
{
    use IntegrationTestHelpers;
    use RefreshDatabase;

    private FakeTelegramMessenger $bot;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('telegram.support.admin_chat_ids', ['111']);
        config()->set('nahsenas.integration_secret', 'test-telegram-secret');
        config()->set('nahsenas.core_base_url', 'https://core.test');

        $this->bot = new FakeTelegramMessenger;
        $this->app->instance(TelegramMessengerInterface::class, $this->bot);

        Http::fake([
            'https://core.test/api/account/me' => Http::response(['id' => 1], 200),
            'https://core.test/api/account/active-platform' => Http::response(['ok' => true], 200),
            'https://core.test/api/integration/economy/revenue-report*' => Http::response([
                'irr_per_coin' => 1000,
                'payments' => ['count' => 3, 'total_irr' => 90000, 'total_coins' => 90],
                'by_type' => [],
            ], 200),
            'https://core.test/api/integration/analytics/overview' => Http::response([
                'members' => [
                    'total' => 50,
                    'verified_count' => 10,
                    'verified_percent' => 20.0,
                    'onboarding_completed' => 40,
                    'onboarding_incomplete' => 10,
                    'by_platform' => ['Telegram' => 50, 'Bale' => 0, 'Web' => 0],
                ],
                'engagement' => [
                    'active_sessions' => 2,
                    'messages_today' => 5,
                ],
                'economy' => [
                    'last_30_days' => [],
                ],
            ], 200),
        ]);
    }

    #[Test]
    public function pay_command_sends_stats_to_configured_admin(): void
    {
        $this->processUpdate($this->telegramMessageUpdateData(1, '111', '/pay'));

        $messages = $this->bot->messagesTo('111');
        $this->assertNotEmpty($messages);
        $this->assertStringContainsString('آمار پرداخت', end($messages)['text']);
        $this->assertStringContainsString('90,000', end($messages)['text']);
    }

    #[Test]
    public function pay_command_is_ignored_for_non_admin(): void
    {
        $this->processUpdate($this->telegramMessageUpdateData(1, '999', '/pay'));

        $this->assertEmpty($this->bot->messagesTo('999'));
    }
}
