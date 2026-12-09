<?php

namespace App\Services\Ai\Onboarding;

use App\Enums\AiOnboardingSessionStatus;
use App\Http\Resources\AiOnboardingStatusResource;
use App\Models\AiOnboardingSession;
use App\Models\User;
use App\Services\Ai\AiOnboardingRequirementsService;

class OnboardingStatusResponder
{
    public function __construct(
        private readonly AiOnboardingRequirementsService $requirements,
        private readonly OnboardingPhaseResolver $phaseResolver,
    ) {}

    /**
     * @param  list<string>|null  $pendingReplies  Multiple sequential messages to animate.
     *                                             When provided, last_reply is set to the final item.
     */
    public function build(
        ?AiOnboardingSession $session,
        User $user,
        string $locale,
        ?string $lastReply = null,
        bool $completed = false,
        ?array $pendingReplies = null,
    ): AiOnboardingStatusResource {
        $user = $user->fresh(['profilePhotos', 'tags', 'ownTags', 'province.country']);

        if (! $completed && $user->onboarding_completed) {
            $completed = true;
        }

        // Always recompute from live user/session state. Cached session.missing_requirements
        // can retain stale photo keys across phase transitions and flip the client back to photo.
        $missing = $session !== null && $session->status === AiOnboardingSessionStatus::Completed
            ? []
            : $this->requirements->computeMissingRequirements($user, $session);

        $conversationPhase = $session !== null && $session->status === AiOnboardingSessionStatus::Completed
            ? null
            : ($session !== null
                ? $this->phaseResolver->resolve($missing, $session, $user)
                : null);

        $resolvedPending = $pendingReplies ?? ($lastReply !== null ? [$lastReply] : []);
        $resolvedPending = array_values(array_filter($resolvedPending, fn (string $s) => trim($s) !== ''));

        return new AiOnboardingStatusResource([
            'session' => $session,
            'user' => $user,
            'last_reply' => $resolvedPending !== [] ? end($resolvedPending) : $lastReply,
            'pending_replies' => $resolvedPending,
            'missing_requirements' => $missing,
            'completed' => $completed,
            'locale' => $locale,
            'conversation_phase' => $conversationPhase,
        ]);
    }

    public function shouldShowNearbyMatchEstimate(User $user, AiOnboardingSession $session): bool
    {
        if ($session->pending_location !== null) {
            return false;
        }

        if ($user->city_id === null) {
            return false;
        }

        if (! $this->requirements->allSelfTagRequirementsMet($user)) {
            return false;
        }

        return $this->requirements->allDesiredTagRequirementsMet($user);
    }
}
