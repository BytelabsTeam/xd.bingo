<?php

namespace App\Services\Ai\Onboarding\Phases;

use App\Http\Resources\AiOnboardingStatusResource;
use App\Models\AiOnboardingSession;
use App\Models\User;
use App\Services\Ai\Onboarding\OnboardingBehaviorSynthesisCoordinator;
use App\Services\Ai\Onboarding\OnboardingMatchPreviewCoordinator;
use App\Services\Ai\Onboarding\OnboardingStatusResponder;

class MatchPreviewPhaseHandler implements OnboardingPhaseHandler
{
    public function __construct(
        private readonly OnboardingStatusResponder $statusResponder,
        private readonly OnboardingMatchPreviewCoordinator $coordinator,
        private readonly OnboardingBehaviorSynthesisCoordinator $behaviorSynthesis,
    ) {}

    public function handle(
        User $user,
        AiOnboardingSession $session,
        array $messages,
        string $userMessage,
        string $locale,
    ): AiOnboardingStatusResource {
        // The match step is interactive (like/dislike) via the dedicated
        // feedback endpoint. A free-text chat turn here just (re)builds the sample
        // list if needed and re-renders — the client should use the buttons.
        // Empty-pool sessions may complete via free-text; with candidates present,
        // every shown profile must be rated via /match-feedback.
        $session->update(['messages' => $messages]);

        $this->coordinator->prepareIfNeeded($user, $session->fresh(), $locale);
        $session = $session->fresh();

        $followup = $this->coordinator->completeEmptyPoolIfApplicable($user, $session, $locale);
        if ($followup !== null) {
            $session = $session->fresh();
            $completed = $this->behaviorSynthesis->drainIfNeeded($user, $session, $locale);
            if ($completed !== null) {
                return $completed;
            }

            return $this->statusResponder->build($session->fresh(), $user, $locale, $followup);
        }

        return $this->statusResponder->build($session, $user, $locale);
    }
}
