<?php

namespace Tests\Feature\Integration;

use App\DTO\Telegram\TelegramUpdateData;
use App\Exceptions\TelegramRateLimitException;
use App\Jobs\ProcessTelegramUpdateJob;
use App\Services\Conversation\ConversationOrchestrator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\TelegramTestHelpers;
use Tests\TestCase;

class IntegrationTelegramJobTest extends TestCase
{
    use RefreshDatabase;
    use TelegramTestHelpers;

    #[Test]
    public function it_redispatches_job_on_telegram_rate_limit(): void
    {
        Queue::fake();

        $update = new TelegramUpdateData(
            updateId: 1,
            type: 'message',
            externalUserId: '1',
            text: '/help',
            callbackQueryId: null,
            callbackData: null,
            messageId: 1,
            replyToMessageId: null,
            startPayload: null,
            hasUnsupportedMedia: false,
            raw: [],
            from: ['id' => 1],
            chat: ['id' => 1, 'type' => 'private'],
        );

        $orchestrator = $this->createMock(ConversationOrchestrator::class);
        $orchestrator->method('process')->willThrowException(new TelegramRateLimitException(5));

        $job = new ProcessTelegramUpdateJob($update);
        $job->handle($orchestrator);

        Queue::assertPushed(ProcessTelegramUpdateJob::class);
    }

    #[Test]
    public function webhook_processes_update_synchronously_without_queue(): void
    {
        Queue::fake();

        Http::fake([
            'https://core.test/*' => Http::response(['id' => 1], 200),
            'https://api.telegram.test/*' => Http::response(['ok' => true, 'result' => []]),
        ]);

        $this->postJson('/telegram/webhook', $this->telegramMessageUpdate(2, '2', '/start'))
            ->assertOk()
            ->assertJson(['ok' => true]);

        Queue::assertNothingPushed();
        Http::assertSent(fn ($r) => str_contains($r->url(), 'sendMessage'));
    }
}
