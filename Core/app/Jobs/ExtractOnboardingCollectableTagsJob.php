<?php

namespace App\Jobs;

use App\Enums\ActionQueue;
use App\Models\AiOnboardingSession;
use App\Services\Ai\Onboarding\OnboardingCollectableTagExtractionCoordinator;
use App\Services\Ai\Onboarding\OnboardingProfileTextSynthesisCoordinator;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class ExtractOnboardingCollectableTagsJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(
        public int $sessionId,
        public string $locale = 'fa',
    ) {
        $this->onQueue(ActionQueue::OnboardingTagExtraction->value);
    }

    public function handle(): void
    {
        $session = AiOnboardingSession::query()->find($this->sessionId);
        if ($session === null) {
            return;
        }

        $user = $session->user;
        if ($user === null) {
            return;
        }

        $meta = is_array($session->collectable_tag_extraction) ? $session->collectable_tag_extraction : [];
        if (($meta['extracted_at'] ?? null) !== null) {
            return;
        }

        app(OnboardingCollectableTagExtractionCoordinator::class)
            ->runExtraction($user, $session, $this->locale);
    }

    public function failed(?Throwable $exception): void
    {
        $session = AiOnboardingSession::query()->find($this->sessionId);
        if ($session === null) {
            return;
        }

        $meta = is_array($session->collectable_tag_extraction) ? $session->collectable_tag_extraction : [];
        $session->update([
            'collectable_tag_extraction' => [
                ...$meta,
                'extracted_at' => now()->toIso8601String(),
                'failed' => true,
                'error' => $exception?->getMessage(),
            ],
        ]);

        $user = $session->user;
        if ($user !== null) {
            app(OnboardingProfileTextSynthesisCoordinator::class)
                ->queueIfNeeded($user, $session->fresh(), $this->locale);
        }

        Log::error('onboarding.collectable_tag_extraction.job_failed', [
            'session_id' => $this->sessionId,
            'error' => $exception?->getMessage(),
        ]);
    }
}
