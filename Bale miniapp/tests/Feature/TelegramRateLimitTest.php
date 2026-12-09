<?php

namespace Tests\Feature;

use App\Services\Telegram\TelegramBotClient;
use App\Exceptions\TelegramRateLimitException;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TelegramRateLimitTest extends TestCase
{
    #[Test]
    public function it_throws_rate_limit_exception_with_retry_after(): void
    {
        Http::fake([
            'https://api.telegram.test/*' => Http::response([
                'ok' => false,
                'error_code' => 429,
                'description' => 'Too Many Requests',
                'parameters' => ['retry_after' => 12],
            ], 429),
        ]);

        $this->expectException(TelegramRateLimitException::class);

        try {
            app(TelegramBotClient::class)->sendMessage('123', 'hello');
        } catch (TelegramRateLimitException $e) {
            $this->assertSame(12, $e->retryAfter);
            throw $e;
        }
    }
}
