<?php

namespace App\Services\Ai\Onboarding\Phases;

use App\Contracts\Ai\AiRegistrationProviderInterface;
use App\DTO\Ai\LocationResolutionResult;
use App\Enums\AiOnboardingStepKind;
use App\Exceptions\BusinessRuleException;
use App\Http\Resources\AiOnboardingStatusResource;
use App\Models\AiOnboardingSession;
use App\Models\User;
use App\Services\Ai\AiOnboardingRequirementsService;
use App\Services\Ai\Onboarding\OnboardingLocationCoordinator;
use App\Services\Ai\Onboarding\OnboardingMessageContextBuilder;
use App\Services\Ai\Onboarding\OnboardingPhaseResolver;
use App\Services\Ai\Onboarding\OnboardingStatusResponder;
use App\Services\Ai\Onboarding\OnboardingStepRegistry;
use App\Services\Ai\Onboarding\Support\OnboardingMessageHelpers;
use App\Services\Ai\Onboarding\Support\OnboardingPhase;
use App\Services\Ai\Onboarding\Support\OnboardingPromptCopy;
use App\Services\Ai\Onboarding\Support\OnboardingStepProgress;
use App\Services\Ai\Onboarding\Support\OnboardingTagPromptResolver;

class LocationPhaseHandler implements OnboardingPhaseHandler
{
    public function __construct(
        private readonly AiRegistrationProviderInterface $ai,
        private readonly OnboardingMessageContextBuilder $context,
        private readonly OnboardingLocationCoordinator $location,
        private readonly OnboardingStatusResponder $statusResponder,
        private readonly OnboardingMessageHelpers $helpers,
        private readonly OnboardingPromptCopy $copy,
        private readonly AiOnboardingRequirementsService $requirements,
        private readonly OnboardingPhaseResolver $phaseResolver,
        private readonly OnboardingStepRegistry $stepRegistry,
        private readonly OnboardingTagPromptResolver $tagPrompts,
        private readonly BaseDataPhaseHandler $baseData,
        private readonly HardcodedMessagePhaseHandler $hardcoded,
    ) {}

    public function handle(
        User $user,
        AiOnboardingSession $session,
        array $messages,
        string $userMessage,
        string $locale,
    ): AiOnboardingStatusResource {
        $result = $this->ai->resolveLocation($messages, $this->context->buildLocationContext(
            $user,
            $locale,
        ));

        return $this->extract($user, $session, $messages, $result, $userMessage, $locale);
    }

    /** @param  list<array{role: string, content?: string, content_type?: string, photo_url?: string}>  $messages */
    public function handleConfirmation(
        User $user,
        AiOnboardingSession $session,
        array $messages,
        string $userMessage,
        string $locale,
    ): AiOnboardingStatusResource {
        $locationStep = $this->locationStep($session);
        if ($locationStep !== null && OnboardingStepProgress::singleQuestionOnly($locationStep)) {
            return $this->advanceAfterSingleQuestionFailure($user, $session, $messages, $locale);
        }

        $answer = $this->helpers->parseYesNo($userMessage);

        if ($answer === null) {
            $session->update(['pending_location' => null]);
            $result = $this->ai->resolveLocation($messages, $this->context->buildLocationContext(
                $user,
                $locale,
            ));

            return $this->extract($user, $session, $messages, $result, $userMessage, $locale);
        }

        $pending = $this->resolvePendingForConfirmation($session, $messages);

        if ($answer === 'yes' && $pending === []) {
            $user->refresh();
            if ($user->city_id !== null) {
                return $this->finalizeLocationApplied($user, $session, $messages, $locale);
            }
        }

        if ($answer === 'no') {
            $reply = $this->copy->locationDeclined($locale);
            $messages[] = ['role' => 'assistant', 'content' => $reply];
            $session->update([
                'messages' => $messages,
                'pending_location' => null,
                'missing_requirements' => $this->requirements->computeMissingRequirements($user, $session),
            ]);

            return $this->statusResponder->build($session->fresh(), $user, $locale, $reply);
        }

        try {
            $this->location->applyToUser($user, $pending);
        } catch (BusinessRuleException $e) {
            if ($e->errorCode === 'location.invalid_city') {
                $reply = $this->copy->locationInvalid($locale);
                $messages[] = ['role' => 'assistant', 'content' => $reply];
                $session->update(['messages' => $messages, 'pending_location' => null]);

                return $this->statusResponder->build($session->fresh(), $user, $locale, $reply);
            }

            throw $e;
        }

        return $this->finalizeLocationApplied($user, $session, $messages, $locale);
    }

    private function generateTransitionReply(AiOnboardingSession $session, string $locale, string $targetPhase): string
    {
        $snapshot = $this->stepRegistry->resolveStepsFor($session);
        $stepData = $this->stepRegistry->findInSnapshot($snapshot, $targetPhase);

        return $this->tagPrompts->reply('ask', $targetPhase, $stepData, $locale);
    }

    /**
     * @param  list<array{role: string, content?: string, content_type?: string, photo_url?: string}>  $messages
     */
    private function extract(
        User $user,
        AiOnboardingSession $session,
        array $messages,
        LocationResolutionResult $result,
        string $userMessage,
        string $locale,
    ): AiOnboardingStatusResource {
        $locationStep = $this->locationStep($session);
        $singleQuestion = OnboardingStepProgress::singleQuestionOnly($locationStep);

        if (! $result->locationValid) {
            if ($singleQuestion) {
                return $this->advanceAfterSingleQuestionFailure(
                    $user,
                    $session,
                    $messages,
                    $locale,
                    $this->copy->locationRetry($locale),
                );
            }

            $reply = $this->copy->locationRetry($locale);
            $messages[] = ['role' => 'assistant', 'content' => $reply];
            $session->update([
                'messages' => $messages,
                'missing_requirements' => $this->requirements->computeMissingRequirements($user, $session),
            ]);

            return $this->statusResponder->build($session->fresh(), $user, $locale, $reply);
        }

        $pending = $this->location->buildPendingLocation($userMessage, $result->location);

        if ($pending === []) {
            if ($singleQuestion) {
                return $this->advanceAfterSingleQuestionFailure(
                    $user,
                    $session,
                    $messages,
                    $locale,
                    $this->copy->locationInvalid($locale),
                );
            }

            $reply = $this->copy->locationInvalid($locale);
            $messages[] = ['role' => 'assistant', 'content' => $reply];
            $session->update([
                'messages' => $messages,
                'missing_requirements' => $this->requirements->computeMissingRequirements($user, $session),
            ]);

            return $this->statusResponder->build($session->fresh(), $user, $locale, $reply);
        }

        if ($singleQuestion) {
            try {
                $this->location->applyToUser($user, $pending);
            } catch (BusinessRuleException $e) {
                if ($e->errorCode === 'location.invalid_city') {
                    return $this->advanceAfterSingleQuestionFailure(
                        $user,
                        $session,
                        $messages,
                        $locale,
                        $this->copy->locationInvalid($locale),
                    );
                }

                throw $e;
            }

            $session->update(['pending_location' => null]);

            return $this->finalizeLocationApplied($user, $session, $messages, $locale);
        }

        $reply = $this->location->confirmationMessage($pending, $locale);
        $messages[] = ['role' => 'assistant', 'content' => $reply];

        $session->update([
            'messages' => $messages,
            'pending_location' => $pending,
            'missing_requirements' => $this->requirements->computeMissingRequirements($user, $session),
        ]);

        return $this->statusResponder->build($session->fresh(), $user, $locale, $reply);
    }

    /**
     * @param  list<array{role: string, content?: string, content_type?: string, photo_url?: string}>  $messages
     */
    private function finalizeLocationApplied(
        User $user,
        AiOnboardingSession $session,
        array $messages,
        string $locale,
    ): AiOnboardingStatusResource {
        $locationStep = $this->locationStep($session);
        if ($locationStep !== null) {
            OnboardingStepProgress::markAnswered($session, (string) $locationStep['key']);
        }

        $user->refresh();
        $missing = $this->requirements->computeMissingRequirements($user, $session);
        // Persist the user turn (e.g. «بله») before chaining so the next phase
        // never reads a stale transcript from the DB.
        $session->update([
            'messages' => $messages,
            'pending_location' => null,
            'missing_requirements' => $missing,
        ]);
        $session->refresh();

        $nextPhase = $this->phaseResolver->resolve($missing, $session, $user);

        if (OnboardingPhase::isTagPhase($nextPhase)) {
            $reply = $this->generateTransitionReply($session, $locale, $nextPhase);

            $messages[] = ['role' => 'assistant', 'content' => $reply];
            $session->update(['messages' => $messages, 'missing_requirements' => $missing]);

            return $this->statusResponder->build($session->fresh(), $user, $locale, $reply);
        }

        if (OnboardingPhase::isBaseDataPhase($nextPhase)) {
            return $this->baseData->askCurrent($user, $session, $messages, $locale);
        }

        if (OnboardingPhaseResolver::isHardcodedPhase($nextPhase)) {
            return $this->hardcoded->openForStepKey(
                $user,
                $session,
                $messages,
                OnboardingPhaseResolver::hardcodedStepKey($nextPhase),
                $locale,
            );
        }

        // Photo / match preview: orchestrator may chain on the next user turn.
        return $this->statusResponder->build($session->fresh(), $user, $locale);
    }

    /**
     * @param  list<array{role: string, content?: string, content_type?: string, photo_url?: string}>  $messages
     */
    private function advanceAfterSingleQuestionFailure(
        User $user,
        AiOnboardingSession $session,
        array $messages,
        string $locale,
        ?string $errorCopy = null,
    ): AiOnboardingStatusResource {
        $locationStep = $this->locationStep($session);
        if ($locationStep !== null) {
            OnboardingStepProgress::markAnswered($session, (string) $locationStep['key']);
        }

        $session->refresh();
        $missing = $this->requirements->computeMissingRequirements($user, $session);
        $nextPhase = $this->phaseResolver->resolve($missing, $session, $user);

        $nextReply = OnboardingPhase::isTagPhase($nextPhase)
            ? $this->generateTransitionReply($session, $locale, $nextPhase)
            : '';

        $reply = trim(($errorCopy ?? '').($nextReply !== '' ? ' '.$nextReply : ''));
        if ($reply !== '') {
            $messages[] = ['role' => 'assistant', 'content' => $reply];
            $session->update([
                'messages' => $messages,
                'pending_location' => null,
                'missing_requirements' => $missing,
            ]);

            return $this->statusResponder->build($session->fresh(), $user, $locale, $reply);
        }

        $session->update([
            'messages' => $messages,
            'pending_location' => null,
            'missing_requirements' => $missing,
        ]);

        if (OnboardingPhase::isBaseDataPhase($nextPhase)) {
            return $this->baseData->askCurrent($user, $session->fresh(), $messages, $locale);
        }

        if (OnboardingPhaseResolver::isHardcodedPhase($nextPhase)) {
            return $this->hardcoded->openForStepKey(
                $user,
                $session->fresh(),
                $messages,
                OnboardingPhaseResolver::hardcodedStepKey($nextPhase),
                $locale,
            );
        }

        return $this->statusResponder->build($session->fresh(), $user, $locale);
    }

    /** @return array<string, mixed> */
    private function resolvePendingForConfirmation(AiOnboardingSession $session, array $messages): array
    {
        $stored = $session->pending_location ?? [];
        if (is_array($stored) && $stored !== []) {
            return $stored;
        }

        $cityMessage = $this->priorUserContentBeforeLocationConfirm($messages);
        if ($cityMessage === '') {
            return [];
        }

        return $this->location->buildPendingLocation($cityMessage, []);
    }

    /**
     * @param  list<array{role: string, content?: string, content_type?: string, photo_url?: string}>  $messages
     */
    private function priorUserContentBeforeLocationConfirm(array $messages): string
    {
        $seenConfirm = false;
        foreach (array_reverse($messages) as $message) {
            if (($message['role'] ?? '') === 'assistant') {
                $content = trim((string) ($message['content'] ?? ''));
                if (
                    str_contains($content, '📍')
                    || str_contains($content, 'درسته؟')
                    || str_contains($content, 'Is your city')
                ) {
                    $seenConfirm = true;

                    continue;
                }
            }

            if ($seenConfirm && ($message['role'] ?? '') === 'user' && ($message['content_type'] ?? '') !== 'image') {
                return trim((string) ($message['content'] ?? ''));
            }
        }

        return '';
    }

    /** @return array<string, mixed>|null */
    private function locationStep(AiOnboardingSession $session): ?array
    {
        $snapshot = $this->stepRegistry->resolveStepsFor($session);

        return $this->stepRegistry->findByKind($snapshot, AiOnboardingStepKind::Location->value);
    }
}
