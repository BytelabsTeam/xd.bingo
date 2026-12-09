<?php

namespace Tests\Feature;

use App\Models\ProcessedWebhookEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\TelegramTestHelpers;
use Tests\TestCase;

class NahsenasWebhookTest extends TestCase
{
    use RefreshDatabase;
    use TelegramTestHelpers;

    #[Test]
    public function it_accepts_valid_core_webhook_and_dispatches_delivery(): void
    {
        Http::fake([
            'https://api.telegram.test/*' => Http::response(['ok' => true, 'result' => []]),
        ]);

        $response = $this->postJson('/webhook', [
            'event_id' => '550e8400-e29b-41d4-a716-446655440000',
            'event_type' => 'ChatMessageReceived',
            'platform' => 'Telegram',
            'external_user_id' => '12345',
            'occurred_at' => '2026-06-03T12:00:00+00:00',
            'data' => [
                'message_id' => 42,
                'session_id' => 7,
                'content_type' => 'Text',
                'body' => 'Hello',
            ],
        ]);

        $response->assertOk()->assertJson(['status' => 'accepted']);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'sendMessage'));
    }

    #[Test]
    public function duplicate_event_id_returns_200_without_resending(): void
    {
        Http::fake([
            'https://api.telegram.test/*' => Http::response(['ok' => true, 'result' => []]),
        ]);

        $payload = [
            'event_id' => '11111111-1111-1111-1111-111111111111',
            'event_type' => 'MatchFound',
            'platform' => 'Telegram',
            'external_user_id' => '12345',
            'occurred_at' => '2026-06-03T12:00:00+00:00',
            'data' => ['session_id' => 1],
        ];

        $this->postJson('/webhook', $payload)->assertOk();
        $this->postJson('/webhook', $payload)->assertOk()->assertJson(['status' => 'duplicate']);

        Http::assertSent(fn ($request) => str_contains($request->url(), 'api.telegram.test'));
        $this->assertSame(1, collect(Http::recorded())->filter(
            fn ($pair) => str_contains($pair[0]->url(), 'api.telegram.test')
        )->count());
    }

    #[Test]
    public function non_telegram_platform_is_ignored(): void
    {
        Http::fake();

        $this->postJson('/webhook', [
            'event_id' => '22222222-2222-2222-2222-222222222222',
            'event_type' => 'MatchFound',
            'platform' => 'Bale',
            'external_user_id' => '12345',
            'occurred_at' => '2026-06-03T12:00:00+00:00',
            'data' => [],
        ])->assertOk()->assertJson(['status' => 'ignored']);

        Http::assertNothingSent();
    }
}
