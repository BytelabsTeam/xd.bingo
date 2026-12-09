<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\TelegramTestHelpers;
use Tests\TestCase;

class TelegramWebhookTest extends TestCase
{
    use RefreshDatabase;
    use TelegramTestHelpers;

    #[Test]
    public function it_accepts_webhook_without_secret(): void
    {
        Http::fake([
            'https://core.test/*' => Http::response(['id' => 1, 'wallet' => ['balance' => 10]], 200),
            'https://api.telegram.test/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]]),
        ]);

        $this->postJson('/telegram/webhook', $this->telegramMessageUpdate(1, '12345', '/start'))
            ->assertOk()
            ->assertJson(['ok' => true]);
    }

    #[Test]
    public function it_processes_private_message_and_calls_core(): void
    {
        Http::fake([
            'https://core.test/*' => Http::response(['id' => 1, 'wallet' => ['balance' => 10]], 200),
            'https://api.telegram.test/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]]),
        ]);

        $response = $this->postJson('/telegram/webhook', $this->telegramMessageUpdate(1, '12345', 'چت تصادفی'));

        $response->assertOk()->assertJson(['ok' => true]);

        Http::assertSent(fn ($request) => $request->url() === 'https://core.test/api/account/me');
    }
}
