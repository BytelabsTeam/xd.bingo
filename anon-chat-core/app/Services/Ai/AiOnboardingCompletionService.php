<?php

namespace App\Services\Ai;

use App\Exceptions\BusinessRuleException;
use App\Support\ApiErrorCode;
use App\Models\AiOnboardingSession;
use App\Models\User;
use App\Services\Chat\NeverChattedMembersStore;
use App\Services\Miniapp\MiniappBootstrapCacheInvalidator;
use App\Services\Referral\ReferralQualificationService;

class AiOnboardingCompletionService
{
    public function __construct(
        private readonly ReferralQualificationService $referralQualification,
        private readonly AiOnboardingRequirementsService $requirements,
        private readonly NeverChattedMembersStore $neverChatted,
    ) {}

    public function complete(User $user, ?AiOnboardingSession $session = null): User
    {
        $missing = $this->requirements->computeMissingRequirements($user, $session);
        if ($missing !== []) {
            throw new BusinessRuleException(
                'Some profile requirements are still missing.',
                ApiErrorCode::OnboardingRequirementsNotMet,
            );
        }

        $user->update(['onboarding_completed' => true]);
        $user->refresh();

        // Bootstrap/profile caches are forever; mid-onboarding warms left
        // onboarding_completed=false. Refresh so the mini app gate does not bounce
        // completed users back to the welcome splash.
        app(MiniappBootstrapCacheInvalidator::class)->refreshProfileAndBootstrap($user);

        if (! $this->neverChatted->userHasAnyChatSession((int) $user->id)) {
            $this->neverChatted->remember((int) $user->id);
        }

        $this->referralQualification->evaluateForUser($user);

        return $user;
    }
}
