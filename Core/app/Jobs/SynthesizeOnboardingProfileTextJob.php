<?php

namespace App\Jobs;

use App\Models\AiOnboardingSession;
use App\Services\Ai\Onboarding\OnboardingProfileTextSynthesisCoordinator;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class SynthesizeOnboardingProfileTextJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(
        public int $sessionId,
        public string $locale = 'fa',
        public bool $onlyFillEmpty = false,
    ) {
        $this->onQueue('core_onboarding_profile_text_synthesis');
    }

    public function handle(): void
    {
        $session = AiOnboardingSession::query()->find($this->sessionId);
        if ($session === null) {
            return;
        }

        app(OnboardingProfileTextSynthesisCoordinator::class)
            ->run($session, $this->locale, onlyFillEmpty: $this->onlyFillEmpty);
    }

    public function failed(?Throwable $exception): void
    {
        $session = AiOnboardingSession::query()->find($this->sessionId);
        if ($session === null) {
            return;
        }

        try {
            app(OnboardingProfileTextSynthesisCoordinator::class)
                ->completeAfterFailure($session, $exception);
        } catch (Throwable $fallbackError) {
            Log::error('onboarding.profile_text_synthesis.failed_handler', [
                'session_id' => $this->sessionId,
                'error' => $fallbackError->getMessage(),
                'original_error' => $exception?->getMessage(),
            ]);
        }
    }
}
