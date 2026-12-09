<?php

namespace App\Services\Ai\Onboarding\Phases;

use App\Enums\TagAssignmentType;
use App\Http\Resources\AiOnboardingStatusResource;
use App\Models\AiOnboardingSession;
use App\Models\User;
use App\Services\Ai\AiOnboardingRequirementsService;
use App\Services\Ai\Onboarding\OnboardingMatchPreviewCoordinator;
use App\Services\Ai\Onboarding\OnboardingPhaseResolver;
use App\Services\Ai\Onboarding\OnboardingStatusResponder;
use App\Services\Ai\Onboarding\OnboardingStepRegistry;
use App\Services\Ai\Onboarding\Support\OnboardingMessageHelpers;
use App\Services\Ai\Onboarding\Support\OnboardingPhase;
use App\Services\Ai\Onboarding\Support\OnboardingPromptCopy;
use App\Services\Ai\Onboarding\Support\OnboardingStepProgress;
use App\Services\Ai\Onboarding\Support\OnboardingTagPromptResolver;

class TagPhaseHandler implements OnboardingPhaseHandler
{
    public function __construct(
        private readonly OnboardingTagPromptResolver $tagPrompts,
        private readonly OnboardingPhaseResolver $phaseResolver,
        private readonly OnboardingStatusResponder $statusResponder,
        private readonly AiOnboardingRequirementsService $requirements,
        private readonly OnboardingMessageHelpers $helpers,
        private readonly OnboardingStepRegistry $stepRegistry,
        private readonly OnboardingMatchPreviewCoordinator $matchPreview,
        private readonly OnboardingPromptCopy $copy,
    ) {}

    public function handle(
        User $user,
        AiOnboardingSession $session,
        array $messages,
        string $userMessage,
        string $locale,
    ): AiOnboardingStatusResource {
        $missing = $this->requirements->computeMissingRequirements($user, $session);
        $phase = $this->phaseResolver->resolve($missing, $session, $user);

        if (! OnboardingPhase::isTagPhase($phase)) {
            return $this->statusResponder->build($session, $user, $locale);
        }

        $snapshot = $this->stepRegistry->resolveStepsFor($session);
        $stepData = $this->stepRegistry->findInSnapshot($snapshot, $phase);

        $lastUser = $this->helpers->lastUserContent($messages);

        // Leftover ok quick-reply (باشه) / bare yes-no must not burn a tag slot.
        // Chips + custom text still advance; only pure ack tokens are rejected.
        if ($lastUser !== '' && $this->helpers->isGenericTagAck($lastUser)) {
            $nudge = $this->copy->tagAckRejected($locale);
            $messages[] = ['role' => 'assistant', 'content' => $nudge];
            $session->update([
                'messages' => $messages,
                'missing_requirements' => $missing,
            ]);

            return $this->statusResponder->build($session->fresh(), $user, $locale, $nudge);
        }

        if ($lastUser !== '') {
            OnboardingStepProgress::markAnswered($session, $phase, $lastUser);
            $session->refresh();
        }

        $user->refresh();
        $missing = $this->requirements->computeMissingRequirements($user, $session);

        $phaseCompleted = OnboardingStepProgress::isAnswered($session, $phase)
            || $this->isPhaseCompleted($phase, $stepData, $missing);

        $nextPhase = $this->phaseResolver->resolve($missing, $session, $user);

        if ($phaseCompleted && ! OnboardingPhase::isTagPhase($nextPhase)) {
            $session->update([
                'messages' => $messages,
                'missing_requirements' => $missing,
            ]);

            $session = $session->fresh();
            $pendingReplies = [];

            if ($nextPhase === OnboardingPhase::MATCH_PREVIEW) {
                $this->matchPreview->prepareIfNeeded($user, $session, $locale);
                $session = $session->fresh();
                $pendingReplies = $this->helpers->pendingAssistantReplies($messages, $session->messages ?? []);
            } elseif ($nextPhase === OnboardingPhase::PHOTO) {
                $intro = $this->copy->photoIntro($locale);
                $conversation = $session->messages ?? $messages;
                $conversation[] = ['role' => 'assistant', 'content' => $intro];
                $session->update([
                    'messages' => $conversation,
                    'missing_requirements' => $missing,
                ]);
                $session = $session->fresh();
                $pendingReplies = [$intro];
            }

            if ($pendingReplies !== []) {
                return $this->statusResponder->build($session, $user, $locale, pendingReplies: $pendingReplies);
            }

            return $this->statusResponder->build($session, $user, $locale);
        }

        if ($phaseCompleted && OnboardingPhase::isTagPhase($nextPhase)) {
            $nextStepData = $this->stepRegistry->findInSnapshot($snapshot, $nextPhase);
            $transitionKind = str_starts_with($phase, 'self_tags_')
                && str_starts_with($nextPhase, 'desired_tags_')
                    ? 'self_to_desired'
                    : 'none';
            $reply = $this->tagPrompts->reply(
                'after_answer',
                $nextPhase,
                $nextStepData,
                $locale,
                $transitionKind,
            );
        } else {
            $reply = $this->tagPrompts->askForStep($stepData, $phase, $locale);
        }

        $messages[] = ['role' => 'assistant', 'content' => $reply];
        $session->update([
            'messages' => $messages,
            'missing_requirements' => $missing,
        ]);

        return $this->statusResponder->build($session->fresh(), $user, $locale, $reply);
    }

    /**
     * Emit the opening ask for the current tag phase without marking it answered.
     * Used when another phase advances into tags in the same request.
     *
     * @param  list<array{role: string, content?: string, content_type?: string, photo_url?: string}>  $messages
     */
    public function askOpening(
        User $user,
        AiOnboardingSession $session,
        array $messages,
        string $locale,
    ): AiOnboardingStatusResource {
        $missing = $this->requirements->computeMissingRequirements($user, $session);
        $phase = $this->phaseResolver->resolve($missing, $session, $user);

        if (! OnboardingPhase::isTagPhase($phase)) {
            return $this->statusResponder->build($session, $user, $locale);
        }

        $snapshot = $this->stepRegistry->resolveStepsFor($session);
        $stepData = $this->stepRegistry->findInSnapshot($snapshot, $phase);
        $reply = $this->tagPrompts->askForStep($stepData, $phase, $locale);

        $messages[] = ['role' => 'assistant', 'content' => $reply];
        $session->update([
            'messages' => $messages,
            'missing_requirements' => $missing,
        ]);

        return $this->statusResponder->build($session->fresh(), $user, $locale, $reply);
    }

    /**
     * @param  list<array{role: string, content?: string, content_type?: string, photo_url?: string}>  $messages
     * @param  array<string, mixed>|null  $stepData
     */
    public function generateReply(
        User $user,
        AiOnboardingSession $session,
        string $locale,
        string $mode,
        string $targetPhase,
        array $messages,
        ?string $completedPhase = null,
        ?string $lastUserAnswer = null,
        string $transitionKind = 'none',
        ?array $stepData = null,
    ): string {
        return $this->tagPrompts->reply($mode, $targetPhase, $stepData, $locale, $transitionKind);
    }

    /**
     * @param  array<string, mixed>|null  $stepData
     * @param  list<string>  $missing
     */
    private function isPhaseCompleted(string $phase, ?array $stepData, array $missing): bool
    {
        $tagTypes = $stepData['tag_types'] ?? [];
        if (! is_array($tagTypes) || $tagTypes === []) {
            return ! in_array($phase, $missing, true);
        }

        $assignment = (string) ($stepData['assignment_type'] ?? 'self');
        $prefix = $assignment === TagAssignmentType::Desired->value ? 'desired_tags_' : 'self_tags_';

        foreach ($tagTypes as $type) {
            if (in_array($prefix.$type, $missing, true)) {
                return false;
            }
        }

        return true;
    }
}
