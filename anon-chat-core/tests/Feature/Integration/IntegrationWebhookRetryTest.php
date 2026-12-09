<?php

namespace Tests\Feature\Integration;

use App\DTO\Integration\IntegrationWebhookPayload;
use App\Enums\ActionQueue;
use App\Enums\MemberEventType;
use App\Enums\Platform;
use App\Jobs\DispatchIntegrationWebhookJob;
use App\Models\User;
use App\Models\UserPlatform;
use App\Services\Integration\IntegrationEventDispatcher;
use App\Services\Integration\IntegrationWebhookClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Concerns\IntegrationTestHelpers;
use Tests\TestCase;

class IntegrationWebhookRetryTest extends TestCase
{
    use IntegrationTestHelpers;
    use RefreshDatabase;

    public function test_job_throws_when_webhook_returns_server_error(): void
    {
        Http::fake([
            self::BALE_WEBHOOK_URL => Http::response('error', 500),
        ]);

        $job = new DispatchIntegrationWebhookJob(
            self::BALE_WEBHOOK_URL,
            $this->samplePayload(),
        );

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('500');

        $job->handle(app(IntegrationWebhookClient::class));
    }

    public function test_job_completes_when_webhook_returns_success(): void
    {
        Http::fake([
            self::BALE_WEBHOOK_URL => Http::response('', 200),
        ]);

        $job = new DispatchIntegrationWebhookJob(
            self::BALE_WEBHOOK_URL,
            $this->samplePayload(),
        );

        $job->handle(app(IntegrationWebhookClient::class));

        Http::assertSent(fn ($request) => $request->url() === self::BALE_WEBHOOK_URL);
    }

    public function test_job_uses_configured_retry_attempts_and_backoff(): void
    {
        config([
            'nahsenas.integration_webhook.max_attempts' => 4,
            'nahsenas.integration_webhook.backoff_seconds' => [5, 15, 45],
        ]);

        $job = new DispatchIntegrationWebhookJob(
            self::BALE_WEBHOOK_URL,
            $this->samplePayload(),
        );

        $this->assertSame(4, $job->tries);
        $this->assertSame([5, 15, 45], $job->backoff);
    }

    public function test_sync_failure_enqueues_retry_job(): void
    {
        Queue::fake([DispatchIntegrationWebhookJob::class]);

        Http::fake([
            self::BALE_WEBHOOK_URL => Http::response('error', 500),
        ]);

        $user = User::factory()->create();
        UserPlatform::query()->create([
            'user_id' => $user->id,
            'platform' => Platform::Bale,
            'external_user_id' => 'bale-retry',
            'linked_at' => now(),
            'last_seen_at' => now(),
        ]);

        app(IntegrationEventDispatcher::class)->dispatchToAllLinkedPlatforms(
            MemberEventType::MatchFound,
            $user,
            ['session_id' => 1],
        );

        Queue::assertPushed(DispatchIntegrationWebhookJob::class, function (DispatchIntegrationWebhookJob $job): bool {
            return $job->queue === ActionQueue::IntegrationWebhookDispatch->value;
        });
    }

    public function test_sync_success_does_not_enqueue_retry_job(): void
    {
        Queue::fake([DispatchIntegrationWebhookJob::class]);

        Http::fake([
            self::BALE_WEBHOOK_URL => Http::response('', 200),
        ]);

        $user = User::factory()->create();
        UserPlatform::query()->create([
            'user_id' => $user->id,
            'platform' => Platform::Bale,
            'external_user_id' => 'bale-ok',
            'linked_at' => now(),
            'last_seen_at' => now(),
        ]);

        app(IntegrationEventDispatcher::class)->dispatchToAllLinkedPlatforms(
            MemberEventType::MatchFound,
            $user,
            ['session_id' => 1],
        );

        Http::assertSentCount(1);
        Queue::assertNotPushed(DispatchIntegrationWebhookJob::class);
    }

    public function test_dispatcher_skips_http_when_webhook_url_missing(): void
    {
        config(['nahsenas.integrations.bale.webhook_url' => '']);
        Queue::fake([DispatchIntegrationWebhookJob::class]);
        Http::fake();

        $user = User::factory()->create();
        UserPlatform::query()->create([
            'user_id' => $user->id,
            'platform' => Platform::Bale,
            'external_user_id' => 'bale-no-url',
            'linked_at' => now(),
            'last_seen_at' => now(),
        ]);

        app(IntegrationEventDispatcher::class)->dispatchToAllLinkedPlatforms(
            MemberEventType::MatchFound,
            $user,
            [],
        );

        Http::assertNothingSent();
        Queue::assertNotPushed(DispatchIntegrationWebhookJob::class);
    }

    private function samplePayload(): IntegrationWebhookPayload
    {
        return new IntegrationWebhookPayload(
            eventId: (string) Str::uuid(),
            eventType: MemberEventType::MatchFound,
            platform: Platform::Bale,
            externalUserId: 'sample-user',
            occurredAt: now()->toIso8601String(),
            data: ['session_id' => 1],
        );
    }
}
