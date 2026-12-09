<?php

namespace App\Services\Onboarding;

use App\Enums\AccountStatus;
use App\Enums\MemberEventType;
use App\Enums\ProductSettingKey;
use App\Jobs\SendOnboardingIncompleteReminderChunkJob;
use App\Models\MemberNotification;
use App\Models\User;
use App\Services\Integration\IntegrationEventDispatcher;
use App\Services\Settings\ProductSettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

class OnboardingIncompleteReminderService
{
    private const TIMEZONE = 'Asia/Tehran';

    private const CHUNK_SIZE = 100;

    private const DEFAULT_MESSAGE = "انبوردینگت هنوز تموم نشده ✨\nبیا توی اپ و پروفایلت رو کامل کن تا بتونی با آدما آشنا شی 👇";

    private const DEFAULT_BUTTON = 'باز کردن اپ';

    public function __construct(
        private readonly ProductSettingsService $settings,
        private readonly IntegrationEventDispatcher $events,
    ) {}

    public function isEnabled(): bool
    {
        return (bool) $this->settings->get(ProductSettingKey::OnboardingIncompleteReminderEnabled, true);
    }

    public function delayHours(): int
    {
        return max(1, min(720, $this->settings->getInt(ProductSettingKey::OnboardingIncompleteReminderDelayHours, 24)));
    }

    public function intervalHours(): int
    {
        return max(1, min(720, $this->settings->getInt(ProductSettingKey::OnboardingIncompleteReminderIntervalHours, 24)));
    }

    public function maxRepeats(): int
    {
        return max(1, min(10, $this->settings->getInt(ProductSettingKey::OnboardingIncompleteReminderMaxRepeats, 3)));
    }

    public function message(): string
    {
        $message = $this->settings->get(ProductSettingKey::OnboardingIncompleteReminderMessage, self::DEFAULT_MESSAGE);

        return is_string($message) ? trim($message) : '';
    }

    public function buttonText(): string
    {
        $button = $this->settings->get(ProductSettingKey::OnboardingIncompleteReminderButtonText, self::DEFAULT_BUTTON);

        if (! is_string($button) || trim($button) === '') {
            return self::DEFAULT_BUTTON;
        }

        return trim($button);
    }

    public function shouldRunNow(): bool
    {
        return $this->isEnabled();
    }

    public function coordinatorLockKey(?int $timestamp = null): string
    {
        $now = $timestamp !== null
            ? CarbonImmutable::createFromTimestamp($timestamp, self::TIMEZONE)
            : CarbonImmutable::now(self::TIMEZONE);

        return 'onboarding_incomplete_reminder:'.$now->format('Y-m-d-H:i');
    }

    public function tryAcquireCoordinatorLock(?int $timestamp = null): bool
    {
        return Cache::add($this->coordinatorLockKey($timestamp), true, now()->addMinutes(2));
    }

    public function dispatchReminders(): void
    {
        // Compare against UTC wall-clock so SQL matches Laravel's stored timestamps
        // even when Carbon::setTestNow() uses a non-UTC timezone.
        $cutoff = CarbonImmutable::now('UTC')->subHours($this->delayHours())->format('Y-m-d H:i:s');

        User::query()
            ->where('onboarding_completed', false)
            ->where('account_status', AccountStatus::Active)
            ->where('created_at', '<=', $cutoff)
            ->orderBy('id')
            ->chunkById(self::CHUNK_SIZE, function ($users): void {
                SendOnboardingIncompleteReminderChunkJob::dispatch(
                    $users->pluck('id')->map(static fn ($id): int => (int) $id)->all(),
                );
            });
    }

    public function remindUser(User $user): void
    {
        if ($user->onboarding_completed) {
            return;
        }

        if ($user->account_status !== AccountStatus::Active) {
            return;
        }

        $body = $this->message();
        if ($body === '') {
            return;
        }

        $maxRepeats = $this->maxRepeats();
        $sentCount = $this->sentCount($user);
        if ($sentCount >= $maxRepeats) {
            return;
        }

        $reminderIndex = $sentCount + 1;

        if ($reminderIndex === 1) {
            if ($user->created_at === null) {
                return;
            }

            $createdAtUtc = CarbonImmutable::parse($user->created_at->format('Y-m-d H:i:s'), 'UTC');
            $eligibleAt = $createdAtUtc->addHours($this->delayHours());
            if (CarbonImmutable::now('UTC')->lt($eligibleAt)) {
                return;
            }
        } elseif ($this->sentWithinInterval($user)) {
            return;
        }

        $this->emit($user, $body, $reminderIndex, $maxRepeats, isTest: false);
    }

    /**
     * Admin panel test send — bypasses delay / interval / max / onboarding gates.
     * Marked is_test so it does not consume production reminder quota.
     *
     * @return array{user_id: int, reminder_index: int, max_repeats: int, body: string, button_text: string}
     */
    public function sendTest(User $user): array
    {
        $body = $this->message();
        if ($body === '') {
            throw new \InvalidArgumentException('onboarding_incomplete_reminder_message is empty.');
        }

        $maxRepeats = $this->maxRepeats();
        $reminderIndex = $this->sentCount($user) + 1;

        $this->emit($user, $body, $reminderIndex, $maxRepeats, isTest: true);

        return [
            'user_id' => (int) $user->id,
            'reminder_index' => $reminderIndex,
            'max_repeats' => $maxRepeats,
            'body' => $body,
            'button_text' => $this->buttonText(),
        ];
    }

    /**
     * @param  array{body: string, button_text: string, reminder_index: int, max_repeats: int, preview: string, is_test?: bool}  $payload
     */
    private function emit(User $user, string $body, int $reminderIndex, int $maxRepeats, bool $isTest): void
    {
        $payload = [
            'body' => $body,
            'button_text' => $this->buttonText(),
            'reminder_index' => $reminderIndex,
            'max_repeats' => $maxRepeats,
            'preview' => $body,
        ];

        if ($isTest) {
            $payload['is_test'] = true;
        }

        $this->events->dispatchToAllLinkedPlatforms(
            MemberEventType::OnboardingIncompleteReminder,
            $user,
            $payload,
        );
    }

    private function sentCount(User $user): int
    {
        return MemberNotification::query()
            ->where('user_id', $user->id)
            ->where('event_type', MemberEventType::OnboardingIncompleteReminder)
            ->where(function ($query): void {
                $query->whereNull('payload->is_test')
                    ->orWhere('payload->is_test', false);
            })
            ->count();
    }

    private function sentWithinInterval(User $user): bool
    {
        $since = CarbonImmutable::now('UTC')->subHours($this->intervalHours())->format('Y-m-d H:i:s');

        return MemberNotification::query()
            ->where('user_id', $user->id)
            ->where('event_type', MemberEventType::OnboardingIncompleteReminder)
            ->where(function ($query): void {
                $query->whereNull('payload->is_test')
                    ->orWhere('payload->is_test', false);
            })
            ->where('created_at', '>', $since)
            ->exists();
    }
}
