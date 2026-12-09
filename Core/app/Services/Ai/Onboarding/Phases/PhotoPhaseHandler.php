<?php

namespace App\Services\Ai\Onboarding\Phases;

use App\Enums\AiOnboardingStepKind;
use App\Http\Resources\AiOnboardingStatusResource;
use App\Models\AiOnboardingSession;
use App\Models\User;
use App\Services\Ai\AiOnboardingRequirementsService;
use App\Services\Ai\Onboarding\OnboardingStatusResponder;
use App\Services\Ai\Onboarding\OnboardingStepRegistry;
use App\Services\Ai\Onboarding\Support\OnboardingPromptCopy;
use App\Services\Ai\Onboarding\Support\OnboardingStepProgress;

class PhotoPhaseHandler implements OnboardingPhaseHandler
{
    public function __construct(
        private readonly OnboardingStatusResponder $statusResponder,
        private readonly AiOnboardingRequirementsService $requirements,
        private readonly OnboardingPromptCopy $copy,
        private readonly OnboardingStepRegistry $stepRegistry,
    ) {}

    public function handle(
        User $user,
        AiOnboardingSession $session,
        array $messages,
        string $userMessage,
        string $locale,
    ): AiOnboardingStatusResource {
        $snapshot = $this->stepRegistry->resolveStepsFor($session);
        $step = $this->stepRegistry->findByKind($snapshot, AiOnboardingStepKind::Photo->value);
        $stepKey = (string) ($step['key'] ?? 'photo');
        $missing = $this->requirements->computeMissingRequirements($user, $session);

        // Text (or chip bleed) during the photo step is not an upload — remind only.
        // Never mark the photo step answered from free text; that caused duplicate intros
        // and let late tag answers "consume" the photo turn in the transcript.
        if (trim($userMessage) !== '') {
            $reply = $this->copy->photoRemind($locale);
            $messages[] = ['role' => 'assistant', 'content' => $reply];
            $session->update([
                'messages' => $messages,
                'missing_requirements' => $missing,
            ]);

            return $this->statusResponder->build($session->fresh(), $user, $locale, $reply);
        }

        if ($step !== null
            && OnboardingStepProgress::singleQuestionOnly($step)
            && OnboardingStepProgress::isAnswered($session, $stepKey)) {
            $session->update([
                'messages' => $messages,
                'missing_requirements' => $missing,
            ]);

            return $this->statusResponder->build($session->fresh(), $user, $locale);
        }

        $reply = OnboardingStepProgress::singleQuestionOnly($step)
            ? $this->copy->photoIntro($locale)
            : $this->copy->photoRemind($locale);

        if ($step !== null && OnboardingStepProgress::singleQuestionOnly($step)) {
            OnboardingStepProgress::markAnswered($session, $stepKey);
            $session->refresh();
        }

        $messages[] = ['role' => 'assistant', 'content' => $reply];

        $session->update([
            'messages' => $messages,
            'missing_requirements' => $this->requirements->computeMissingRequirements($user, $session),
        ]);

        return $this->statusResponder->build($session->fresh(), $user, $locale, $reply);
    }
}
