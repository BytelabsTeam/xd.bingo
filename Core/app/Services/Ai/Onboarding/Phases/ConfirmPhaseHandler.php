<?php

namespace App\Services\Ai\Onboarding\Phases;

use App\Http\Resources\AiOnboardingStatusResource;
use App\Models\AiOnboardingSession;
use App\Models\User;
use App\Services\Ai\AiOnboardingRequirementsService;
use App\Services\Ai\Onboarding\OnboardingBehaviorSynthesisCoordinator;
use App\Services\Ai\Onboarding\OnboardingStatusResponder;

class ConfirmPhaseHandler implements OnboardingPhaseHandler
{
    public function __construct(
        private readonly OnboardingStatusResponder $statusResponder,
        private readonly AiOnboardingRequirementsService $requirements,
        private readonly OnboardingBehaviorSynthesisCoordinator $behaviorSynthesis,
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

        $session->refresh();
        $user->refresh()->load(['profilePhotos', 'tags', 'province.country']);

        $this->behaviorSynthesis->drainIfNeeded($user, $session, $locale);

        $completed = $this->behaviorSynthesis->finalizeIfReady($user, $session->fresh(), $locale);
        if ($completed !== null) {
            return $completed;
        }

        return $this->statusResponder->build($session, $user, $locale);
    }
}
