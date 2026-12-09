<?php

namespace Tests\Feature;

use App\Models\TelegramConversation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\TelegramTestHelpers;
use Tests\TestCase;

class TelegramUpdateDedupeTest extends TestCase
{
    use RefreshDatabase;
    use TelegramTestHelpers;

    #[Test]
    public function it_ignores_duplicate_update_id(): void
    {
        Http::fake([
            'https://core.test/*' => Http::response(['id' => 1], 200),
            'https://api.telegram.test/*' => Http::response(['ok' => true, 'result' => []]),
        ]);

        $headers = ['X-Telegram-Bot-Api-Secret-Token' => 'test-webhook-secret'];
        $payload = $this->telegramMessageUpdate(100, '555', '/start');

        $this->withHeaders($headers)->postJson('/telegram/webhook', $payload)->assertOk();
        $this->withHeaders($headers)->postJson('/telegram/webhook', $payload)->assertOk();

        $conversation = TelegramConversation::query()->where('external_user_id', '555')->first();

        $this->assertSame(100, $conversation?->last_update_id);

        $coreCalls = collect(Http::recorded())->filter(
            fn ($pair) => str_contains($pair[0]->url(), 'core.test')
        )->count();

        $this->assertSame(2, $coreCalls);
    }
}
