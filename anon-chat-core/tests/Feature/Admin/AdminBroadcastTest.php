<?php

namespace Tests\Feature\Admin;

use App\Enums\AccountStatus;
use App\Enums\BroadcastStatus;
use App\Enums\MemberEventType;
use App\Enums\Platform;
use App\Jobs\DeliverSystemBroadcastJob;
use App\Models\SystemBroadcast;
use App\Models\User;
use App\Models\UserPlatform;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\IntegrationTestHelpers;

class AdminBroadcastTest extends AdminTestCase
{
    use IntegrationTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config([
            'nahsenas.integrations.telegram.secret' => self::TELEGRAM_SECRET,
            'nahsenas.integrations.telegram.webhook_url' => self::TELEGRAM_WEBHOOK_URL,
        ]);
        Http::fake([
            self::TELEGRAM_WEBHOOK_URL => Http::response(['ok' => true], 200),
        ]);
    }

    public function test_create_broadcast_dispatches_job_immediately_when_unscheduled(): void
    {
        Queue::fake();
        $this->actingAsAdmin();

        $this->postJson('/api/admin/broadcasts', [
            'body' => 'Hello everyone',
            'segment' => [
                'exclude_banned' => true,
                'exclude_deleted' => true,
                'exclude_suspended' => true,
            ],
        ])
            ->assertCreated()
            ->assertJsonPath('body', 'Hello everyone')
            ->assertJsonPath('status', BroadcastStatus::Pending->value);

        Queue::assertPushed(DeliverSystemBroadcastJob::class);
    }

    public function test_create_broadcast_delays_job_when_scheduled_in_future(): void
    {
        Queue::fake();
        Carbon::setTestNow('2026-07-29 10:00:00');
        $this->actingAsAdmin();

        $scheduled = now()->addHour()->toIso8601String();

        $this->postJson('/api/admin/broadcasts', [
            'body' => 'Later message',
            'scheduled_at' => $scheduled,
        ])->assertCreated();

        Queue::assertPushed(DeliverSystemBroadcastJob::class, function (DeliverSystemBroadcastJob $job): bool {
            return $job->delay !== null;
        });
    }

    public function test_preview_counts_active_platform_audience(): void
    {
        $this->seedTelegramMember(['display_name' => 'A']);
        $this->seedTelegramMember(['display_name' => 'B']);
        User::factory()->create([
            'display_name' => 'WebOnly',
            'active_platform' => Platform::Web,
            'account_status' => AccountStatus::Active,
            'onboarding_completed' => true,
        ]);

        $this->actingAsAdmin();

        $this->postJson('/api/admin/broadcasts/preview', [
            'segment' => [
                'exclude_banned' => true,
                'exclude_deleted' => true,
                'exclude_suspended' => true,
            ],
        ])
            ->assertOk()
            ->assertJsonPath('recipient_count', 2);
    }

    public function test_preview_respects_onboarding_and_exclude_toggles(): void
    {
        $this->seedTelegramMember([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
        ]);
        $this->seedTelegramMember([
            'onboarding_completed' => false,
            'account_status' => AccountStatus::Active,
        ]);
        $banned = $this->seedTelegramMember([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Banned,
        ]);

        $this->actingAsAdmin();

        $this->postJson('/api/admin/broadcasts/preview', [
            'segment' => [
                'onboarding_completed' => true,
                'exclude_banned' => true,
                'exclude_deleted' => true,
                'exclude_suspended' => true,
            ],
        ])
            ->assertOk()
            ->assertJsonPath('recipient_count', 1);

        $this->postJson('/api/admin/broadcasts/preview', [
            'segment' => [
                'onboarding_completed' => true,
                'exclude_banned' => false,
                'exclude_deleted' => true,
                'exclude_suspended' => true,
            ],
        ])
            ->assertOk()
            ->assertJsonPath('recipient_count', 2);

        $this->assertNotNull($banned->id);
    }

    public function test_delivery_job_sends_webhook_and_does_not_bump_last_active_at(): void
    {
        $stale = now()->subDays(10);
        $member = $this->seedTelegramMember([
            'last_active_at' => $stale,
            'onboarding_completed' => true,
        ]);

        $broadcast = SystemBroadcast::query()->create([
            'title' => 'Test',
            'body' => 'Ping from admin',
            'segment' => [
                'exclude_banned' => true,
                'exclude_deleted' => true,
                'exclude_suspended' => true,
            ],
            'status' => BroadcastStatus::Pending,
        ]);

        (new DeliverSystemBroadcastJob($broadcast->id))->handle(
            app(\App\Services\Admin\AdminBroadcastAudienceQuery::class),
            app(\App\Services\Admin\AdminMessageDeliveryService::class),
        );

        $broadcast->refresh();
        $member->refresh();

        $this->assertSame(BroadcastStatus::Sent, $broadcast->status);
        $this->assertSame(1, $broadcast->recipient_count);
        $this->assertSame(1, $broadcast->sent_count);
        $this->assertSame(0, $broadcast->failed_count);
        $this->assertTrue($member->last_active_at->equalTo($stale));

        Http::assertSent(function ($request) {
            $payload = json_decode($request->body(), true);

            return $request->url() === self::TELEGRAM_WEBHOOK_URL
                && is_array($payload)
                && ($payload['event_type'] ?? null) === MemberEventType::AdminMessage->value
                && (($payload['data']['body'] ?? null) === 'Ping from admin');
        });
    }

    public function test_send_message_to_member_succeeds_without_bumping_activity(): void
    {
        $stale = now()->subDays(3);
        $member = $this->seedTelegramMember(['last_active_at' => $stale]);
        $this->actingAsAdmin();

        $this->postJson("/api/admin/members/{$member->id}/send-message", [
            'body' => 'Hi there',
        ])
            ->assertOk()
            ->assertJsonPath('ok', true);

        $member->refresh();
        $this->assertTrue($member->last_active_at->equalTo($stale));
    }

    public function test_send_message_fails_when_no_active_messenger(): void
    {
        $member = User::factory()->create([
            'active_platform' => Platform::Web,
            'account_status' => AccountStatus::Active,
        ]);
        $this->actingAsAdmin();

        $this->postJson("/api/admin/members/{$member->id}/send-message", [
            'body' => 'Hi',
        ])->assertStatus(422);
    }

    public function test_upload_broadcast_media(): void
    {
        $this->actingAsAdmin();

        $this->post('/api/admin/broadcasts/media', [
            'file' => UploadedFile::fake()->image('promo.jpg', 100, 100),
        ])
            ->assertCreated()
            ->assertJsonStructure(['media_ref', 'media_kind', 'mime_type', 'size_bytes', 'media_url']);
    }

    /** @param  array<string, mixed>  $attributes */
    private function seedTelegramMember(array $attributes = []): User
    {
        $user = User::factory()->create(array_merge([
            'active_platform' => Platform::Telegram,
            'account_status' => AccountStatus::Active,
            'onboarding_completed' => true,
            'last_active_at' => now()->subDay(),
        ], $attributes));

        UserPlatform::query()->create([
            'user_id' => $user->id,
            'platform' => Platform::Telegram,
            'external_user_id' => 'tg-'.$user->id,
            'linked_at' => now(),
            'last_seen_at' => now(),
        ]);

        return $user;
    }
}
