<?php

namespace App\Services\Ai\Onboarding\Phases;

use App\Http\Resources\AiOnboardingStatusResource;
use App\Models\AiOnboardingSession;
use App\Models\User;
use App\Services\Ai\AiOnboardingRequirementsService;
use App\Services\Ai\Onboarding\OnboardingBehaviorSynthesisCoordinator;
use App\Services\Ai\Onboarding\OnboardingStatusResponder;

class BehaviorSynthesisPhaseHandler implements OnboardingPhaseHandler
{
    public function __construct(
        private readonly OnboardingBehaviorSynthesisCoordinator $behaviorSynthesis,
        private readonly AiOnboardingRequirementsService $requirements,
        private readonly OnboardingStatusResponder $statusResponder,
    ) {}

    public function handle(
        User $user,
        AiOnboardingSession $session,
        array $messages,
        string $userMessage,
        string $locale,
    ): AiOnboardingStatusResource {
        $session->update([
            'messages' => $messages,
            'missing_requirements' => $this->requirements->computeMissingRequirements($user, $session),
        ]);

        $completed = $this->behaviorSynthesis->drainIfNeeded($user, $session->fresh(), $locale);
        if ($completed !== null) {
            return $completed;
        }

        $user->refresh()->load(['profilePhotos', 'tags', 'province.country']);
        $session->refresh();

        return $this->statusResponder->build($session, $user, $locale);
    }
}
