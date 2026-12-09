<?php

namespace Tests\Feature\Integration;

use App\Enums\ConversationState;
use App\Services\BotProduct\BotMenuLabels;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\IntegrationTestHelpers;
use Tests\TestCase;

class IntegrationBotPreviewMenuTest extends TestCase
{
    use IntegrationTestHelpers;
    use RefreshDatabase;

    private const PREVIEW_ID = '103063134';

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('telegram.preview_chat_ids', [self::PREVIEW_ID]);
    }

    #[Test]
    public function preview_user_gets_reply_keyboard_menu_on_start(): void
    {
        Http::fake([
            'https://core.test/*' => Http::response(['id' => 1, 'onboarding_completed' => true], 200),
            'https://api.telegram.test/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]]),
        ]);

        $this->processUpdate($this->telegramMessageUpdateData(1, self::PREVIEW_ID, '/start'));

        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), 'sendMessage')) {
                return false;
            }

            $data = $request->data();
            $keyboard = $data['reply_markup']['keyboard'] ?? null;

            return is_array($keyboard)
                && ($keyboard[0][0]['text'] ?? null) === BotMenuLabels::CONNECT
                && ($keyboard[1][0]['text'] ?? null) === BotMenuLabels::SEARCH;
        });

        $this->assertConversationState(self::PREVIEW_ID, ConversationState::MainMenu);
    }

    #[Test]
    public function non_preview_user_keeps_legacy_inline_welcome(): void
    {
        Http::fake([
            'https://core.test/*' => Http::response(['id' => 1], 200),
            'https://api.telegram.test/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]]),
        ]);

        $this->processUpdate($this->telegramMessageUpdateData(2, '10', '/start'));

        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), 'sendMessage')) {
                return false;
            }

            $data = $request->data();
            $inline = $data['reply_markup']['inline_keyboard'] ?? [];

            return isset($inline[0][0]['web_app']['url'])
                && ($inline[1][0]['callback_data'] ?? null) === 'support:begin'
                && ! isset($data['reply_markup']['keyboard']);
        });
    }

    #[Test]
    public function feature_button_guides_to_miniapp_when_onboarding_incomplete(): void
    {
        Http::fake([
            'https://core.test/api/account/me' => Http::response([
                'id' => 1,
                'onboarding_completed' => false,
            ], 200),
            'https://core.test/*' => Http::response(['id' => 1], 200),
            'https://api.telegram.test/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]]),
        ]);

        $this->seedConversation(self::PREVIEW_ID, ConversationState::MainMenu);
        $this->processUpdate($this->telegramMessageUpdateData(3, self::PREVIEW_ID, BotMenuLabels::CONNECT));

        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), 'sendMessage')) {
                return false;
            }

            $data = $request->data();
            $text = (string) ($data['text'] ?? '');

            return str_contains($text, 'آنبوردینگ')
                && str_contains($text, 'مینی‌اپ')
                && isset($data['reply_markup']['inline_keyboard'][0][0]['web_app']['url']);
        });

        Http::assertNotSent(fn ($r) => str_contains($r->url(), '/api/random-match'));
    }

    #[Test]
    public function connect_button_joins_random_match_queue_when_onboarded(): void
    {
        Http::fake([
            'https://core.test/api/account/me' => Http::response([
                'id' => 1,
                'onboarding_completed' => true,
            ], 200),
            'https://core.test/api/account/active-platform' => Http::response(['ok' => true], 200),
            'https://core.test/*' => Http::response(['id' => 1], 200),
            'https://api.telegram.test/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]]),
        ]);

        $rpc = $this->mock(\App\Contracts\Core\MemberRpcClientInterface::class);
        $rpc->shouldReceive('call')
            ->withArgs(fn ($uid, $method, $path) => $path === 'random-match/join')
            ->once()
            ->andReturn(['state' => 'searching']);
        $rpc->shouldReceive('call')
            ->withArgs(fn ($uid, $method, $path) => $path === 'random-match/status')
            ->once()
            ->andReturn(['state' => 'searching']);
        $rpc->shouldReceive('call')
            ->withArgs(fn ($uid, $method, $path) => $path === 'wallet/balance')
            ->once()
            ->andReturn(['balance' => 20]);
        $this->app->instance(\App\Contracts\Core\MemberRpcClientInterface::class, $rpc);

        $this->seedConversation(self::PREVIEW_ID, ConversationState::MainMenu);
        $this->processUpdate($this->telegramMessageUpdateData(4, self::PREVIEW_ID, BotMenuLabels::CONNECT));

        $this->assertConversationState(self::PREVIEW_ID, ConversationState::RandomMatchSearching);

        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), 'sendMessage')) {
                return false;
            }

            $data = $request->data();
            $keyboard = $data['reply_markup']['keyboard'] ?? [];

            return str_contains((string) ($data['text'] ?? ''), 'ناشناس')
                && ($keyboard[0][0]['text'] ?? null) === BotMenuLabels::CANCEL_SEARCH;
        });
    }

    #[Test]
    public function referral_button_shows_share_link_when_onboarded(): void
    {
        Http::fake([
            'https://core.test/api/account/me' => Http::response([
                'id' => 1,
                'onboarding_completed' => true,
            ], 200),
            'https://core.test/*' => Http::response(['id' => 1], 200),
            'https://api.telegram.test/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]]),
        ]);

        $rpc = $this->mock(\App\Contracts\Core\MemberRpcClientInterface::class);
        $rpc->shouldReceive('call')
            ->withArgs(fn ($uid, $method, $path) => $path === 'referral/code')
            ->once()
            ->andReturn([
                'referral_code' => 'ABC123',
                'share_url' => 'https://t.me/XD_AppBot/miniapp?startapp=ref_ABC123',
            ]);
        $rpc->shouldReceive('call')
            ->withArgs(fn ($uid, $method, $path) => $path === 'referral/rewards-summary')
            ->once()
            ->andReturn([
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
                ],
                'next_milestone' => [
                    'milestone_key' => 'plus',
                    'plan_code' => 'plus',
                    'threshold' => 10,
                    'remaining' => 3,
                ],
            ]);
        $this->app->instance(\App\Contracts\Core\MemberRpcClientInterface::class, $rpc);

        $this->seedConversation(self::PREVIEW_ID, ConversationState::MainMenu);
        $this->processUpdate($this->telegramMessageUpdateData(5, self::PREVIEW_ID, BotMenuLabels::REFERRAL));

        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), 'sendMessage')) {
                return false;
            }

            $data = $request->data();
            $text = (string) ($data['text'] ?? '');

            return str_contains($text, 'ABC123')
                && str_contains($text, 'دعوت')
                && str_contains($text, '7')
                && str_contains($text, 'پلاس')
                && ! str_contains($text, 'روز پلن');
        });
    }
}
