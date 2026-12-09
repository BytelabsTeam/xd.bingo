<?php

namespace Tests\Feature\Onboarding;

use App\Enums\AccountStatus;
use App\Enums\MemberEventType;
use App\Enums\Platform;
use App\Enums\ProductSettingKey;
use App\Jobs\DispatchOnboardingIncompleteRemindersJob;
use App\Jobs\SendOnboardingIncompleteReminderChunkJob;
use App\Models\MemberNotification;
use App\Models\User;
use App\Models\UserPlatform;
use App\Services\Onboarding\OnboardingIncompleteReminderService;
use App\Services\Settings\ProductSettingsService;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\IntegrationTestHelpers;
use Tests\TestCase;

class OnboardingIncompleteReminderTest extends TestCase
{
    use IntegrationTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
    }

    private function configure(array $overrides = []): void
    {
        app(ProductSettingsService::class)->setMany(array_merge([
            ProductSettingKey::OnboardingIncompleteReminderEnabled->value => true,
            ProductSettingKey::OnboardingIncompleteReminderDelayHours->value => 24,
            ProductSettingKey::OnboardingIncompleteReminderIntervalHours->value => 24,
            ProductSettingKey::OnboardingIncompleteReminderMaxRepeats->value => 3,
            ProductSettingKey::OnboardingIncompleteReminderMessage->value => 'بیا انبوردینگ رو تموم کن',
            ProductSettingKey::OnboardingIncompleteReminderButtonText->value => 'باز کردن اپ',
        ], $overrides));
    }

    private function incompleteMember(?Carbon $createdAt = null): User
    {
        $createdAt ??= now()->subHours(25);

        $user = User::factory()->create([
            'onboarding_completed' => false,
            'account_status' => AccountStatus::Active,
        ]);

        User::query()->whereKey($user->id)->update([
            'created_at' => $createdAt->copy()->utc()->format('Y-m-d H:i:s'),
            'updated_at' => $createdAt->copy()->utc()->format('Y-m-d H:i:s'),
        ]);

        UserPlatform::query()->create([
            'user_id' => $user->id,
            'platform' => Platform::Telegram,
            'external_user_id' => 'tg-onboarding-'.$user->id,
            'linked_at' => now(),
            'last_seen_at' => now(),
        ]);

        return $user->fresh();
    }

    public function test_remind_user_emits_webhook_after_delay(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-08-08 12:00:00', 'Asia/Tehran'));
        $this->configure();

        Http::fake([
            self::TELEGRAM_WEBHOOK_URL => Http::response('', 200),
        ]);

        $user = $this->incompleteMember(Carbon::parse('2026-08-07 11:00:00', 'Asia/Tehran'));
        $service = app(OnboardingIncompleteReminderService::class);

        $service->remindUser($user);
        $service->remindUser($user);

        $this->assertSame(1, MemberNotification::query()
            ->where('user_id', $user->id)
            ->where('event_type', MemberEventType::OnboardingIncompleteReminder)
            ->count());

        Http::assertSent(fn ($request) => $request['event_type'] === 'OnboardingIncompleteReminder'
            && ($request['data']['body'] ?? null) === 'بیا انبوردینگ رو تموم کن'
            && ($request['data']['button_text'] ?? null) === 'باز کردن اپ'
            && ($request['data']['reminder_index'] ?? null) === 1
            && ($request['data']['max_repeats'] ?? null) === 3
            && ($request['data']['preview'] ?? null) === 'بیا انبوردینگ رو تموم کن');

        Carbon::setTestNow();
    }

    public function test_remind_user_skips_before_delay(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-08-08 12:00:00', 'Asia/Tehran'));
        $this->configure();

        Http::fake();

        $user = $this->incompleteMember(Carbon::parse('2026-08-08 01:00:00', 'Asia/Tehran'));
        app(OnboardingIncompleteReminderService::class)->remindUser($user);

        $this->assertSame(0, MemberNotification::query()
            ->where('user_id', $user->id)
            ->where('event_type', MemberEventType::OnboardingIncompleteReminder)
            ->count());

        Http::assertNothingSent();

        Carbon::setTestNow();
    }

    public function test_second_reminder_respects_interval_and_max_repeats(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-08-08 12:00:00', 'Asia/Tehran'));
        $this->configure([
            ProductSettingKey::OnboardingIncompleteReminderMaxRepeats->value => 2,
            ProductSettingKey::OnboardingIncompleteReminderIntervalHours->value => 24,
        ]);

        Http::fake([
            self::TELEGRAM_WEBHOOK_URL => Http::response('', 200),
        ]);

        $user = $this->incompleteMember(Carbon::parse('2026-08-07 11:00:00', 'Asia/Tehran'));
        $service = app(OnboardingIncompleteReminderService::class);

        $service->remindUser($user);
        $this->assertSame(1, MemberNotification::query()
            ->where('user_id', $user->id)
            ->where('event_type', MemberEventType::OnboardingIncompleteReminder)
            ->count());

        // Still inside the 24h interval — must not send again.
        Carbon::setTestNow(Carbon::parse('2026-08-09 11:59:00', 'Asia/Tehran'));
        app(OnboardingIncompleteReminderService::class)->remindUser($user->fresh());
        $this->assertSame(1, MemberNotification::query()
            ->where('user_id', $user->id)
            ->where('event_type', MemberEventType::OnboardingIncompleteReminder)
            ->count());

        Carbon::setTestNow(Carbon::parse('2026-08-09 12:01:00', 'Asia/Tehran'));
        app(OnboardingIncompleteReminderService::class)->remindUser($user->fresh());
        $this->assertSame(2, MemberNotification::query()
            ->where('user_id', $user->id)
            ->where('event_type', MemberEventType::OnboardingIncompleteReminder)
            ->count());

        Carbon::setTestNow(Carbon::parse('2026-08-10 13:00:00', 'Asia/Tehran'));
        app(OnboardingIncompleteReminderService::class)->remindUser($user->fresh());
        $this->assertSame(2, MemberNotification::query()
            ->where('user_id', $user->id)
            ->where('event_type', MemberEventType::OnboardingIncompleteReminder)
            ->count());

        Carbon::setTestNow();
    }

    public function test_skips_completed_onboarding_and_empty_message(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-08-08 12:00:00', 'Asia/Tehran'));
        $this->configure();

        Http::fake();

        $completed = $this->incompleteMember();
        $completed->forceFill(['onboarding_completed' => true])->save();
        app(OnboardingIncompleteReminderService::class)->remindUser($completed->fresh());

        $this->configure([
            ProductSettingKey::OnboardingIncompleteReminderMessage->value => '   ',
        ]);
        $incomplete = $this->incompleteMember();
        app(OnboardingIncompleteReminderService::class)->remindUser($incomplete);

        $this->assertSame(0, MemberNotification::query()
            ->where('event_type', MemberEventType::OnboardingIncompleteReminder)
            ->count());

        Carbon::setTestNow();
    }

    public function test_coordinator_dispatches_chunk_when_enabled(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-08-08 12:00:00', 'Asia/Tehran'));
        Cache::flush();
        $this->configure();

        $user = $this->incompleteMember(Carbon::parse('2026-08-07 11:00:00', 'Asia/Tehran'));
        $service = app(OnboardingIncompleteReminderService::class);

        $this->assertTrue($service->shouldRunNow());
        Queue::fake([SendOnboardingIncompleteReminderChunkJob::class]);

        (new DispatchOnboardingIncompleteRemindersJob)->handle($service);

        Queue::assertPushed(SendOnboardingIncompleteReminderChunkJob::class, function (SendOnboardingIncompleteReminderChunkJob $job) use ($user): bool {
            return in_array($user->id, $job->userIds, true);
        });

        Carbon::setTestNow();
    }

    public function test_coordinator_skips_when_disabled(): void
    {
        $this->configure([
            ProductSettingKey::OnboardingIncompleteReminderEnabled->value => false,
        ]);

        Queue::fake([SendOnboardingIncompleteReminderChunkJob::class]);

        (new DispatchOnboardingIncompleteRemindersJob)->handle(app(OnboardingIncompleteReminderService::class));

        Queue::assertNothingPushed();
    }
}
