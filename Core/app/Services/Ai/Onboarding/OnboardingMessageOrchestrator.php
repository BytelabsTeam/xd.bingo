<?php

namespace App\Services\Ai\Onboarding;

use App\Http\Resources\AiOnboardingStatusResource;
use App\Models\AiOnboardingSession;
use App\Models\User;
use App\Services\Ai\AiOnboardingRequirementsService;
use App\Services\Ai\Onboarding\Phases\AppearanceOwnTagPhaseHandler;
use App\Services\Ai\Onboarding\Phases\BaseDataPhaseHandler;
use App\Services\Ai\Onboarding\Phases\BehaviorSynthesisPhaseHandler;
use App\Services\Ai\Onboarding\Phases\ConfirmPhaseHandler;
use App\Services\Ai\Onboarding\Phases\HardcodedMessagePhaseHandler;
use App\Services\Ai\Onboarding\Phases\LocationPhaseHandler;
use App\Services\Ai\Onboarding\Phases\LookingForPhaseHandler;
use App\Services\Ai\Onboarding\Phases\MatchPreviewPhaseHandler;
use App\Services\Ai\Onboarding\Phases\PhotoPhaseHandler;
use App\Services\Ai\Onboarding\Phases\TagPhaseHandler;
use App\Services\Ai\Onboarding\Support\OnboardingPhase;

class OnboardingMessageOrchestrator
{
    public function __construct(
        private readonly AiOnboardingRequirementsService $requirements,
        private readonly OnboardingPhaseResolver $phaseResolver,
        private readonly OnboardingStepRegistry $stepRegistry,
        private readonly BaseDataPhaseHandler $baseData,
        private readonly LocationPhaseHandler $location,
        private readonly LookingForPhaseHandler $lookingFor,
        private readonly AppearanceOwnTagPhaseHandler $appearance,
        private readonly TagPhaseHandler $tags,
        private readonly MatchPreviewPhaseHandler $matchPreview,
        private readonly PhotoPhaseHandler $photo,
        private readonly BehaviorSynthesisPhaseHandler $behaviorSynthesis,
        private readonly ConfirmPhaseHandler $confirm,
        private readonly HardcodedMessagePhaseHandler $hardcoded,
        private readonly OnboardingStatusResponder $statusResponder,
    ) {}

    /**
     * @param  list<array{role: string, content?: string, content_type?: string, photo_url?: string}>  $messages
     * @param  list<int>|null  $ownTagIds
     */
    public function dispatch(
        User $user,
        AiOnboardingSession $session,
        array $messages,
        string $userMessage,
        string $locale,
        ?array $ownTagIds = null,
        ?string $lookingFor = null,
    ): AiOnboardingStatusResource {
        $missing = $this->requirements->computeMissingRequirements($user, $session);
        $phase = $this->phaseResolver->resolve($missing, $session, $user);

        $response = match (true) {
            OnboardingPhaseResolver::isHardcodedPhase($phase) => $this->hardcoded->dispatchForPhase(
                $user,
                $session,
                $messages,
                $userMessage,
                $locale,
                $phase,
            ),
            OnboardingPhase::isBaseDataPhase($phase) => $this->baseData->handle($user, $session, $messages, $userMessage, $locale),
            $phase === OnboardingPhase::LOCATION_CONFIRM => $this->location->handleConfirmation($user, $session, $messages, $userMessage, $locale),
            $phase === OnboardingPhase::LOCATION => $this->location->handle($user, $session, $messages, $userMessage, $locale),
            OnboardingPhase::isLookingForPhase($phase) => $this->lookingFor->handleSelection(
                $user,
                $session,
                $messages,
                $locale,
                $lookingFor,
            ),
            OnboardingPhase::isOwnTagAppearancePhase($phase) => $this->appearance->handleSelection(
                $user,
                $session,
                $messages,
                $locale,
                $ownTagIds,
            ),
            OnboardingPhase::isTagPhase($phase) => $this->tags->handle($user, $session, $messages, $userMessage, $locale),
            $phase === OnboardingPhase::MATCH_PREVIEW => $this->matchPreview->handle($user, $session, $messages, $userMessage, $locale),
            $phase === OnboardingPhase::PHOTO => $this->photo->handle($user, $session, $messages, $userMessage, $locale),
            $phase === OnboardingPhase::BEHAVIOR_SYNTHESIS => $this->behaviorSynthesis->handle($user, $session, $messages, $userMessage, $locale),
            default => $this->confirm->handle($user, $session, $messages, $userMessage, $locale),
        };

        return $this->chainNextPhaseIfNeeded($user, $session, $messages, $userMessage, $locale, $response);
    }

    /**
     * Emit the opening prompt for the session's current phase without consuming a
     * user answer. Used by GET /status and POST recovery paths.
     *
     * @param  list<array{role: string, content?: string, content_type?: string, photo_url?: string}>  $messages
     */
    public function emitCurrentPhaseOpening(
        User $user,
        AiOnboardingSession $session,
        array $messages,
        string $locale,
    ): AiOnboardingStatusResource {
        $user = $user->fresh();
        $session = $session->fresh();
        $missing = $this->requirements->computeMissingRequirements($user, $session);
        $phase = $this->phaseResolver->resolve($missing, $session, $user);

        $persisted = is_array($session->messages) ? $session->messages : [];
        $conversation = count($messages) >= count($persisted) ? $messages : $persisted;

        if ($phase === OnboardingPhase::LOCATION_CONFIRM) {
            return $this->statusResponder->build($session, $user, $locale);
        }

        if (OnboardingPhaseResolver::isHardcodedPhase($phase)) {
            return $this->hardcoded->openForStepKey(
                $user,
                $session,
                $conversation,
                OnboardingPhaseResolver::hardcodedStepKey($phase),
                $locale,
            );
        }

        if ($phase === OnboardingPhase::PHOTO) {
            return $this->photo->handle($user, $session, $conversation, '', $locale);
        }

        if (OnboardingPhase::isLookingForPhase($phase)) {
            return $this->lookingFor->askOpening($user, $session, $conversation, $locale);
        }

        if (OnboardingPhase::isOwnTagAppearancePhase($phase)) {
            return $this->appearance->askOpening($user, $session, $conversation, $locale);
        }

        if (OnboardingPhase::isTagPhase($phase)) {
            return $this->tags->askOpening($user, $session, $conversation, $locale);
        }

        if (OnboardingPhase::isBaseDataPhase($phase)) {
            return $this->baseData->askCurrent($user, $session, $conversation, $locale);
        }

        return $this->statusResponder->build($session, $user, $locale);
    }

    /**
     * A completed step can advance the session without emitting assistant content.
     * Chain once so the client receives the next opening prompt via last_reply /
     * pending_replies (auto-advance hardcoded, pending hardcoded, or photo intro).
     *
     * Tag openings are emitted by the completing handlers themselves — do not re-enter
     * TagPhaseHandler here, or the previous user answer would mark the next tag answered.
     *
     * @param  list<array{role: string, content?: string, content_type?: string, photo_url?: string}>  $messages
     */
    private function chainNextPhaseIfNeeded(
        User $user,
        AiOnboardingSession $session,
        array $messages,
        string $userMessage,
        string $locale,
        AiOnboardingStatusResource $response,
    ): AiOnboardingStatusResource {
        if ($this->responseHasAssistantContent($response)) {
            return $response;
        }

        $session = $session->fresh();
        if ($session === null) {
            return $response;
        }

        $user = $user->fresh();
        $missing = $this->requirements->computeMissingRequirements($user, $session);
        $phase = $this->phaseResolver->resolve($missing, $session, $user);

        // Prefer the in-request transcript (includes the latest user turn) when the
        // completing handler has not persisted a longer message list yet.
        $persisted = is_array($session->messages) ? $session->messages : [];
        $conversation = count($messages) >= count($persisted) ? $messages : $persisted;

        if (OnboardingPhaseResolver::isHardcodedPhase($phase)) {
            $stepKey = OnboardingPhaseResolver::hardcodedStepKey($phase);
            $snapshot = $this->stepRegistry->resolveStepsFor($session);
            $step = $this->stepRegistry->findInSnapshot($snapshot, $stepKey)
                ?? $this->stepRegistry->findByKey($stepKey);

            if ($step === null) {
                return $response;
            }

            // Never pass the previous phase's user answer (e.g. location «بله») into
            // the hardcoded opening — it would be consumed as a hardcoded reply.
            return $this->hardcoded->openForStepKey(
                $user,
                $session,
                $conversation,
                $stepKey,
                $locale,
            );
        }

        if ($phase === OnboardingPhase::PHOTO) {
            return $this->photo->handle($user, $session, $conversation, '', $locale);
        }

        if (OnboardingPhase::isLookingForPhase($phase)) {
            return $this->lookingFor->askOpening($user, $session, $conversation, $locale);
        }

        if (OnboardingPhase::isOwnTagAppearancePhase($phase)) {
            return $this->appearance->askOpening($user, $session, $conversation, $locale);
        }

        if (OnboardingPhase::isTagPhase($phase)) {
            return $this->tags->askOpening($user, $session, $conversation, $locale);
        }

        if (OnboardingPhase::isBaseDataPhase($phase)) {
            return $this->baseData->askCurrent($user, $session, $conversation, $locale);
        }

        return $response;
    }

    private function responseHasAssistantContent(AiOnboardingStatusResource $response): bool
    {
        /** @var array<string, mixed> $payload */
        $payload = $response->resource;
        $pending = $payload['pending_replies'] ?? [];
        $lastReply = $payload['last_reply'] ?? null;

        if (is_array($pending) && $pending !== []) {
            foreach ($pending as $item) {
                if (is_string($item) && trim($item) !== '') {
                    return true;
                }
            }
        }

        return is_string($lastReply) && trim($lastReply) !== '';
    }
}
