<?php

namespace App\Services\BotProduct;

use App\Contracts\Telegram\TelegramMessengerInterface;
use App\Services\Telegram\BotMenuBuilder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Shared /start-style welcome used by GlobalCommandHandler and Mini App session-open.
 */
class BotWelcomeSender
{
    private const THROTTLE_PREFIX = 'miniapp:session_open_welcome:';

    public function __construct(
        private readonly TelegramMessengerInterface $telegram,
        private readonly BotMenuBuilder $menuBuilder,
        private readonly BotPreviewRegistry $preview,
        private readonly BotOnboardingGate $onboardingGate,
    ) {}

    public function sendWelcome(string $externalUserId): void
    {
        if ($this->preview->isPreview($externalUserId)) {
            $this->telegram->sendMessage(
                $externalUserId,
                BotProductMessages::previewWelcome(),
                array_merge(
                    $this->menuBuilder->buildPreviewMainMenu(),
                    ['parse_mode' => 'HTML'],
                ),
            );

            return;
        }

        $incomplete = ! $this->onboardingGate->isCompleted($externalUserId);
        $welcome = $incomplete
            ? BotProductMessages::startWelcomeFirstTime()
            : BotProductMessages::startWelcomeReturning();

        $this->telegram->sendMessage(
            $externalUserId,
            $welcome,
            $this->menuBuilder->buildWelcomeButtons($incomplete),
        );
    }

    /**
     * Send a /start-like welcome at most once per throttle window so Mini App
     * opens bump the bot chat without spamming on rapid reopen / retries.
     */
    public function sendWelcomeThrottled(string $externalUserId): bool
    {
        $ttl = max(60, (int) config('miniapp.session_open_welcome_ttl_seconds', 900));
        $key = self::THROTTLE_PREFIX.$externalUserId;

        if (! Cache::add($key, 1, $ttl)) {
            return false;
        }

        try {
            $this->sendWelcome($externalUserId);

            return true;
        } catch (\Throwable $e) {
            Cache::forget($key);

            Log::warning('miniapp_session_open_welcome_failed', [
                'external_user_id' => $externalUserId,
                'message' => $e->getMessage(),
            ]);

            throw $e;
        }
    }
}
