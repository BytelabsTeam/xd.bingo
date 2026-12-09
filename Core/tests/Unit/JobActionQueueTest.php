<?php

namespace Tests\Unit;

use App\DTO\Integration\IntegrationWebhookPayload;
use App\Enums\ActionQueue;
use App\Enums\MemberEventType;
use App\Enums\Platform;
use App\Jobs\DeliverSystemBroadcastJob;
use App\Jobs\DispatchIntegrationWebhookJob;
use App\Jobs\DispatchNeverChattedRebuildJob;
use App\Jobs\ExpireDirectRequestsJob;
use App\Jobs\ProcessRandomQueueJob;
use Illuminate\Support\Str;
use Tests\TestCase;

class JobActionQueueTest extends TestCase
{
    public function test_process_random_queue_job_uses_matching_queue(): void
    {
        $job = new ProcessRandomQueueJob;

        $this->assertSame(ActionQueue::MatchingRandomMatchProcess->value, $job->queue);
    }

    public function test_dispatch_integration_webhook_job_uses_integration_queue(): void
    {
        $job = new DispatchIntegrationWebhookJob(
            'https://example.test/webhook',
            $this->samplePayload(),
        );

        $this->assertSame(ActionQueue::IntegrationWebhookDispatch->value, $job->queue);
    }

    public function test_expire_direct_requests_job_uses_direct_request_queue(): void
    {
        $job = new ExpireDirectRequestsJob;

        $this->assertSame(ActionQueue::DirectRequestExpire->value, $job->queue);
    }

    public function test_never_chatted_rebuild_job_uses_direct_request_queue(): void
    {
        $job = new DispatchNeverChattedRebuildJob;

        $this->assertSame(ActionQueue::DirectRequestExpire->value, $job->queue);
    }

    public function test_deliver_system_broadcast_job_uses_admin_queue(): void
    {
        $job = new DeliverSystemBroadcastJob(1);

        $this->assertSame(ActionQueue::AdminBroadcastDeliver->value, $job->queue);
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
