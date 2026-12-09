<?php

namespace App\Services\Ai\Onboarding;

use App\Enums\AiOnboardingSessionStatus;
use App\Http\Resources\AiOnboardingStatusResource;
use App\Models\AiOnboardingSession;
use App\Models\User;
use App\Services\Ai\AiOnboardingCompletionService;
use App\Services\Ai\AiOnboardingRequirementsService;
use App\Services\Ai\Onboarding\Support\OnboardingPromptCopy;

/**
     * End-of-flow drain: queue catalog tag extract (and profile-text if already extracted), then complete immediately.
 */
class OnboardingBehaviorSynthesisCoordinator
{
    public function __construct(
        private readonly OnboardingCollectableTagExtractionCoordinator $collectableTagExtraction,
        private readonly OnboardingProfileTextSynthesisCoordinator $profileTextSynthesis,
        private readonly AiOnboardingRequirementsService $requirements,
        private readonly AiOnboardingCompletionService $completion,
        private readonly OnboardingStatusResponder $statusResponder,
        private readonly OnboardingPromptCopy $copy,
    ) {}

    /**
     * Run extract + profile-text drain inline, then finalize when requirements are met.
     */
    public function drainIfNeeded(User $user, AiOnboardingSession $session, string $locale): ?AiOnboardingStatusResource
    {
        if ($user->onboarding_completed) {
            return $this->finalizeIfReady($user, $session, $locale);
        }

        $this->collectableTagExtraction->queueIfNeeded($user, $session, $locale);
        $session = $session->fresh();
        $meta = is_array($session->collectable_tag_extraction) ? $session->collectable_tag_extraction : [];
        if (($meta['extracted_at'] ?? null) !== null) {
            $this->profileTextSynthesis->queueIfNeeded($user, $session, $locale);
        }

        return $this->finalizeIfReady($user, $session->fresh(), $locale);
    }

    public function finalizeIfReady(User $user, AiOnboardingSession $session, string $locale): ?AiOnboardingStatusResource
    {
        if ($user->onboarding_completed) {
            return null;
        }

        $missing = $this->requirements->computeMissingRequirements($user, $session);
        if ($missing !== []) {
            return null;
        }

        $celebration = $this->copy->completionCelebration($locale);
        $messages = $session->messages ?? [];
        $messages[] = ['role' => 'assistant', 'content' => $celebration];

        $user = $this->completion->complete($user, $session);
        $session->update([
            'status' => AiOnboardingSessionStatus::Completed,
            'messages' => $messages,
            'missing_requirements' => [],
        ]);

        return $this->statusResponder->build($session->fresh(), $user, $locale, $celebration, completed: true);
    }
}
