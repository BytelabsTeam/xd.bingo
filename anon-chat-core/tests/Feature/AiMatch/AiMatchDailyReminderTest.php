<?php

namespace Tests\Feature\AiMatch;

use App\Enums\AccountStatus;
use App\Enums\Gender as GenderEnum;
use App\Enums\MemberEventType;
use App\Enums\Platform;
use App\Enums\ProductSettingKey;
use App\Enums\TagAssignmentType;
use App\Enums\TagSource;
use App\Enums\TagType;
use App\Events\Realtime\MemberNotificationBroadcast;
use App\Jobs\DispatchAiMatchDailyRemindersJob;
use App\Jobs\SendAiMatchDailyReminderChunkJob;
use App\Models\AiMatchListEntry;
use App\Models\MemberNotification;
use App\Models\Tag;
use App\Models\User;
use App\Models\UserPlatform;
use App\Services\AiMatch\AiMatchListCache;
use App\Services\AiMatch\AiMatchPeriod;
use App\Services\AiMatch\AiMatchReminderService;
use App\Services\Settings\ProductSettingsService;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\IntegrationTestHelpers;
use Tests\TestCase;

class AiMatchDailyReminderTest extends TestCase
{
    use IntegrationTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
    }

    private function makeTag(string $name): Tag
    {
        return Tag::query()->create([
            'name' => $name,
            'name_normalized' => strtolower($name),
            'type' => TagType::Lifestyle->value,
        ]);
    }

    private function eligibleViewer(): User
    {
        $tag = $this->makeTag('travel-'.uniqid());
        $viewer = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => GenderEnum::Male,
        ]);
        $viewer->tags()->syncWithoutDetaching([
            $tag->id => [
                'assignment_type' => TagAssignmentType::Desired->value,
                'source' => TagSource::AiOnboarding->value,
            ],
        ]);

        for ($i = 0; $i < 3; $i++) {
            $candidate = User::factory()->create([
                'onboarding_completed' => true,
                'account_status' => AccountStatus::Active,
                'gender' => GenderEnum::Female,
            ]);
            $candidate->profilePhotos()->create([
                'storage_path' => 'p/'.$candidate->id.'.jpg',
                'is_primary' => true,
                'face_detected' => true,
            ]);
            $candidate->tags()->syncWithoutDetaching([
                $tag->id => [
                    'assignment_type' => TagAssignmentType::Self->value,
                    'source' => TagSource::AiOnboarding->value,
                ],
            ]);
        }

        return $viewer;
    }

    private function setReminderTime(string $time, bool $enabled = true): void
    {
        app(ProductSettingsService::class)->setMany([
            ProductSettingKey::AiMatchDailyReminderTime->value => $time,
            ProductSettingKey::AiMatchDailyReminderEnabled->value => $enabled,
        ]);
    }

    public function test_should_run_now_respects_admin_time_and_enabled_flag(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-07-05 09:00:00', 'Asia/Tehran'));
        $this->setReminderTime('09:00');

        $service = app(AiMatchReminderService::class);
        $this->assertTrue($service->shouldRunNow());
        $this->assertFalse($service->shouldRunNow(Carbon::parse('2026-07-05 10:00:00', 'Asia/Tehran')->getTimestamp()));

        $this->setReminderTime('09:00', false);
        $this->assertFalse(app(AiMatchReminderService::class)->shouldRunNow());

        Carbon::setTestNow();
    }

    public function test_remind_user_generates_list_and_emits_notification_once_per_period(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-07-05 09:00:00', 'Asia/Tehran'));

        Http::fake([
            self::TELEGRAM_WEBHOOK_URL => Http::response('', 200),
        ]);

        $viewer = $this->eligibleViewer();
        UserPlatform::query()->create([
            'user_id' => $viewer->id,
            'platform' => Platform::Telegram,
            'external_user_id' => 'tg-reminder-'.$viewer->id,
            'linked_at' => now(),
            'last_seen_at' => now(),
        ]);

        $periodDate = app(AiMatchPeriod::class)->periodKey();
        $service = app(AiMatchReminderService::class);

        $service->remindUser($viewer, $periodDate);
        $service->remindUser($viewer, $periodDate);

        $this->assertSame(1, MemberNotification::query()
            ->where('user_id', $viewer->id)
            ->where('event_type', MemberEventType::AiMatchDailyReady)
            ->count());

        $this->assertSame(3, AiMatchListEntry::query()
            ->where('viewer_id', $viewer->id)
            ->whereDate('period_date', $periodDate)
            ->count());

        $this->assertNotNull(
            app(AiMatchListCache::class)->getList($viewer->id, $periodDate),
        );

        Http::assertSent(fn ($request) => $request['event_type'] === 'AiMatchDailyReady'
            && ($request['data']['period_id'] ?? null) === $periodDate
            && ($request['data']['preview'] ?? null) === 'Your daily AI matches are ready');

        Carbon::setTestNow();
    }

    public function test_coordinator_job_dispatches_chunk_jobs_at_configured_time(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-07-05 09:00:00', 'Asia/Tehran'));
        Cache::flush();
        $this->setReminderTime('09:00');

        $viewer = $this->eligibleViewer();
        Queue::fake([SendAiMatchDailyReminderChunkJob::class]);

        (new DispatchAiMatchDailyRemindersJob)->handle(app(AiMatchReminderService::class));

        Queue::assertPushed(SendAiMatchDailyReminderChunkJob::class, function (SendAiMatchDailyReminderChunkJob $job) use ($viewer): bool {
            return in_array($viewer->id, $job->userIds, true);
        });

        Carbon::setTestNow();
    }

    public function test_coordinator_job_skips_when_time_does_not_match(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-07-05 08:30:00', 'Asia/Tehran'));
        $this->setReminderTime('09:00');

        Queue::fake([SendAiMatchDailyReminderChunkJob::class]);

        (new DispatchAiMatchDailyRemindersJob)->handle(app(AiMatchReminderService::class));

        Queue::assertNothingPushed();

        Carbon::setTestNow();
    }

    public function test_disabled_notification_preference_skips_realtime_broadcast(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-07-05 09:00:00', 'Asia/Tehran'));
        Event::fake([MemberNotificationBroadcast::class]);

        $viewer = $this->eligibleViewer();
        $viewer->update([
            'member_preferences' => [
                'delivery_mode' => 'ActivePlatformOnly',
                'events' => [
                    MemberEventType::AiMatchDailyReady->value => false,
                ],
            ],
        ]);

        app(AiMatchReminderService::class)->remindUser($viewer, app(AiMatchPeriod::class)->periodKey());

        Event::assertNotDispatched(MemberNotificationBroadcast::class);
        $this->assertDatabaseHas('member_notifications', [
            'user_id' => $viewer->id,
            'event_type' => MemberEventType::AiMatchDailyReady->value,
        ]);

        Carbon::setTestNow();
    }

    public function test_remind_user_skips_when_within_interval_days(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-07-05 09:00:00', 'Asia/Tehran'));

        app(ProductSettingsService::class)->setMany([
            ProductSettingKey::AiMatchReminderIntervalDays->value => 3,
        ]);

        $viewer = $this->eligibleViewer();
        $service = app(AiMatchReminderService::class);
        $periodDate = app(AiMatchPeriod::class)->periodKey();

        $service->remindUser($viewer, $periodDate);
        $this->assertSame(1, MemberNotification::query()
            ->where('user_id', $viewer->id)
            ->where('event_type', MemberEventType::AiMatchDailyReady)
            ->count());

        Carbon::setTestNow(Carbon::parse('2026-07-06 09:00:00', 'Asia/Tehran'));
        $nextPeriod = app(AiMatchPeriod::class)->periodKey();
        $service->remindUser($viewer, $nextPeriod);

        $this->assertSame(1, MemberNotification::query()
            ->where('user_id', $viewer->id)
            ->where('event_type', MemberEventType::AiMatchDailyReady)
            ->count());

        Carbon::setTestNow(Carbon::parse('2026-07-08 09:00:00', 'Asia/Tehran'));
        $laterPeriod = app(AiMatchPeriod::class)->periodKey();
        $service->remindUser($viewer, $laterPeriod);

        $this->assertSame(2, MemberNotification::query()
            ->where('user_id', $viewer->id)
            ->where('event_type', MemberEventType::AiMatchDailyReady)
            ->count());

        Carbon::setTestNow();
    }
}
