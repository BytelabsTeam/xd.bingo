<?php

namespace App\Services\AiMatch;

use App\Enums\AccountStatus;
use App\Enums\MemberEventType;
use App\Enums\ProductSettingKey;
use App\Jobs\SendAiMatchDailyReminderChunkJob;
use App\Models\MemberNotification;
use App\Models\User;
use App\Services\Integration\IntegrationEventDispatcher;
use App\Services\Settings\ProductSettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

class AiMatchReminderService
{
    private const TIMEZONE = 'Asia/Tehran';

    private const CHUNK_SIZE = 100;

    public function __construct(
        private readonly AiMatchService $aiMatch,
        private readonly AiMatchPeriod $period,
        private readonly ProductSettingsService $settings,
        private readonly IntegrationEventDispatcher $events,
    ) {}

    public function isEnabled(): bool
    {
        return (bool) $this->settings->get(ProductSettingKey::AiMatchDailyReminderEnabled, false);
    }

    public function reminderTime(): string
    {
        $time = $this->settings->get(ProductSettingKey::AiMatchDailyReminderTime, '09:00');

        return is_string($time) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)
            ? $time
            : '09:00';
    }

    public function reminderIntervalDays(): int
    {
        return max(1, $this->settings->getInt(ProductSettingKey::AiMatchReminderIntervalDays, 3));
    }

    public function shouldRunNow(?int $timestamp = null): bool
    {
        if (! $this->isEnabled()) {
            return false;
        }

        return $this->now($timestamp)->format('H:i') === $this->reminderTime();
    }

    public function coordinatorLockKey(?int $timestamp = null): string
    {
        $now = $this->now($timestamp);

        return 'ai_match_reminder:'.$this->period->periodKey($now->getTimestamp()).':'.$now->format('H:i');
    }

    public function tryAcquireCoordinatorLock(?int $timestamp = null): bool
    {
        return Cache::add($this->coordinatorLockKey($timestamp), true, now()->addMinutes(2));
    }

    public function dispatchDailyReminders(): void
    {
        $periodDate = $this->period->periodKey();

        User::query()
            ->where('onboarding_completed', true)
            ->where('account_status', AccountStatus::Active)
            ->orderBy('id')
            ->chunkById(self::CHUNK_SIZE, function ($users) use ($periodDate): void {
                SendAiMatchDailyReminderChunkJob::dispatch(
                    $users->pluck('id')->map(static fn ($id): int => (int) $id)->all(),
                    $periodDate,
                );
            });
    }

    public function remindUser(User $user, string $periodDate): void
    {
        if ($this->hasReminderForPeriod($user, $periodDate)) {
            return;
        }

        if ($this->isWithinReminderInterval($user)) {
            return;
        }

        $this->aiMatch->ensureTodayList($user, $periodDate);

        $this->events->dispatchToAllLinkedPlatforms(
            MemberEventType::AiMatchDailyReady,
            $user,
            [
                'period_id' => $periodDate,
                'list_size' => max(1, $this->settings->getInt(ProductSettingKey::AiMatchListSize, 5)),
                'first_period_free' => $this->aiMatch->isFirstPeriodFree($user, $periodDate),
                'preview' => 'Your daily AI matches are ready',
            ],
        );
    }

    private function hasReminderForPeriod(User $user, string $periodDate): bool
    {
        return MemberNotification::query()
            ->where('user_id', $user->id)
            ->where('event_type', MemberEventType::AiMatchDailyReady)
            ->where('payload->period_id', $periodDate)
            ->exists();
    }

    /**
     * Skip when the user already received AiMatchDailyReady within the last
     * (interval_days - 1) full Tehran calendar days before today — i.e. fire
     * at most once every N Tehran days (default 3).
     */
    private function isWithinReminderInterval(User $user): bool
    {
        $intervalDays = $this->reminderIntervalDays();
        if ($intervalDays <= 1) {
            return false;
        }

        $last = MemberNotification::query()
            ->where('user_id', $user->id)
            ->where('event_type', MemberEventType::AiMatchDailyReady)
            ->orderByDesc('created_at')
            ->value('created_at');

        if ($last === null) {
            return false;
        }

        $lastTehran = CarbonImmutable::parse($last)->timezone(self::TIMEZONE)->startOfDay();
        $todayTehran = $this->now()->startOfDay();
        $daysSince = $lastTehran->diffInDays($todayTehran);

        return $daysSince < $intervalDays;
    }

    private function now(?int $timestamp = null): CarbonImmutable
    {
        if ($timestamp !== null) {
            return CarbonImmutable::createFromTimestamp($timestamp, self::TIMEZONE);
        }

        return CarbonImmutable::now(self::TIMEZONE);
    }
}
