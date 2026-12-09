<?php

namespace Tests\Feature\Integration;

use App\Enums\ConversationState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\IntegrationTestHelpers;
use Tests\TestCase;

class IntegrationMainMenuTest extends TestCase
{
    use IntegrationTestHelpers;
    use RefreshDatabase;

    #[Test]
    public function it_sends_first_time_welcome_when_onboarding_incomplete(): void
    {
        Http::fake([
            'https://core.test/*' => Http::response(['id' => 1, 'onboarding_completed' => false], 200),
            'https://api.telegram.test/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]]),
        ]);

        $this->processUpdate($this->telegramMessageUpdateData(1, '10', '/start'));

        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), 'sendMessage')) {
                return false;
            }

            $data = $request->data();
            $text = (string) ($data['text'] ?? '');
            $inline = $data['reply_markup']['inline_keyboard'] ?? [];

            return str_contains($text, 'به ایکسدی خوش اومدی')
                && str_contains($text, 'Find Someone')
                && count($inline) === 2
                && ($inline[0][0]['text'] ?? null) === 'Find Someone'
                && isset($inline[0][0]['web_app']['url'])
                && ($inline[1][0]['callback_data'] ?? null) === 'support:begin';
        });
    }

    #[Test]
    public function it_sends_returning_welcome_when_onboarding_completed(): void
    {
        Http::fake([
            'https://core.test/*' => Http::response(['id' => 1, 'onboarding_completed' => true], 200),
            'https://api.telegram.test/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]]),
        ]);

        $this->processUpdate($this->telegramMessageUpdateData(1, '10', '/start'));

        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), 'sendMessage')) {
                return false;
            }

            $data = $request->data();
            $text = (string) ($data['text'] ?? '');
            $inline = $data['reply_markup']['inline_keyboard'] ?? [];

            return str_contains($text, 'سلام')
                && str_contains($text, 'مینی اپ')
                && ! str_contains($text, 'به ایکسدی خوش اومدی')
                && ($inline[0][0]['text'] ?? null) === 'Find Someone'
                && isset($inline[0][0]['web_app']['url']);
        });
    }

    #[Test]
    public function it_transitions_to_main_menu_state_on_start(): void
    {
        Http::fake([
            'https://core.test/*' => Http::response(['id' => 1], 200),
            'https://api.telegram.test/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]]),
        ]);

        $this->processUpdate($this->telegramMessageUpdateData(2, '11', '/start'));

        $this->assertConversationState('11', ConversationState::MainMenu);
    }

    #[Test]
    public function it_does_not_include_reply_keyboard_in_start_response(): void
    {
        Http::fake([
            'https://core.test/*' => Http::response(['id' => 1], 200),
            'https://api.telegram.test/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]]),
        ]);

        $this->processUpdate($this->telegramMessageUpdateData(3, '12', '/start'));

        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), 'sendMessage')) {
                return false;
            }

            $data = $request->data();

            return ! isset($data['reply_markup']['keyboard']);
        });
    }

    #[Test]
    public function it_checks_onboarding_via_account_me_on_start(): void
    {
        Http::fake([
            'https://core.test/*' => Http::response(['id' => 1, 'onboarding_completed' => false], 200),
            'https://api.telegram.test/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]]),
        ]);

        $this->processUpdate($this->telegramMessageUpdateData(10, '20', '/start'));

        Http::assertSent(fn ($r) => str_contains($r->url(), '/api/account/me'));
        Http::assertNotSent(fn ($r) => str_contains($r->url(), '/api/profile'));
    }
}
