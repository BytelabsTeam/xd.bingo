<?php

namespace App\Services\Ai\Onboarding\Phases;

use App\Enums\AiOnboardingStepKind;
use App\Http\Resources\AiOnboardingStatusResource;
use App\Models\AiOnboardingSession;
use App\Models\User;
use App\Services\Ai\AiOnboardingRequirementsService;
use App\Services\Ai\Onboarding\OnboardingPhaseResolver;
use App\Services\Ai\Onboarding\OnboardingStatusResponder;
use App\Services\Ai\Onboarding\OnboardingStepRegistry;
use App\Services\Ai\Onboarding\Support\OnboardingMessageHelpers;
use App\Services\Ai\Onboarding\Support\OnboardingPhase;
use App\Services\Ai\Onboarding\Support\OnboardingPromptCopy;
use App\Services\Ai\Onboarding\Support\OnboardingStepProgress;

/**
 * Drives admin-defined hardcoded message steps. The step row carries an ordered
 * list of assistant messages; we send them one at a time and capture each user reply.
 * Tag extraction for configured steps runs in batch at onboarding end.
 *
 * When extraction_config.auto_advance = true the final message is sent immediately
 * (no user reply required to advance). If the next phase is a tag phase the handler
 * bundles that question into pending_replies so the client can animate both messages
 * in sequence.
 */
class HardcodedMessagePhaseHandler implements OnboardingPhaseHandler
{
    public function __construct(
        private readonly AiOnboardingRequirementsService $requirements,
        private readonly OnboardingStatusResponder $statusResponder,
        private readonly OnboardingStepRegistry $stepRegistry,
        private readonly OnboardingMessageHelpers $helpers,
        private readonly OnboardingPhaseResolver $phaseResolver,
        private readonly TagPhaseHandler $tagPhaseHandler,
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

        if (! OnboardingPhaseResolver::isHardcodedPhase($phase)) {
            return $this->statusResponder->build($session, $user, $locale);
        }

        return $this->dispatchForPhase($user, $session, $messages, $userMessage, $locale, $phase);
    }

    /**
     * Route a hardcoded phase turn: open the step when its copy was never sent,
     * otherwise treat the user message as an answer.
     *
     * @param  list<array{role: string, content?: string, content_type?: string, photo_url?: string}>  $messages
     */
    public function dispatchForPhase(
        User $user,
        AiOnboardingSession $session,
        array $messages,
        string $userMessage,
        string $locale,
        string $phase,
    ): AiOnboardingStatusResource {
        $stepKey = OnboardingPhaseResolver::hardcodedStepKey($phase);
        $snapshot = $this->stepRegistry->resolveStepsFor($session);
        $step = $this->resolveStep($stepKey, $snapshot);

        if ($step === null) {
            $session->update(['messages' => $messages]);

            return $this->statusResponder->build($session->fresh(), $user, $locale);
        }

        if (! $this->hasSentStepContent($messages, $step, $locale)) {
            return $this->openForStepKey($user, $session, $messages, $stepKey, $locale);
        }

        $missing = $this->requirements->computeMissingRequirements($user, $session);

        return $this->runStep(
            $user,
            $session,
            $messages,
            $userMessage,
            $locale,
            $step,
            $stepKey,
            $missing,
        );
    }

    /**
     * Open a specific hardcoded step by key without treating the latest user turn
     * as an answer to that step (used after location confirm / empty-turn recovery).
     *
     * @param  list<array{role: string, content?: string, content_type?: string, photo_url?: string}>  $messages
     */
    public function openForStepKey(
        User $user,
        AiOnboardingSession $session,
        array $messages,
        string $stepKey,
        string $locale,
    ): AiOnboardingStatusResource {
        $missing = $this->requirements->computeMissingRequirements($user, $session);
        $snapshot = $this->stepRegistry->resolveStepsFor($session);
        $step = $this->resolveStep($stepKey, $snapshot);

        if ($step === null) {
            $session->update(['messages' => $messages]);

            return $this->statusResponder->build($session->fresh(), $user, $locale);
        }

        $session = $this->resetStaleHardcodedProgress($session, $stepKey, $messages, $step, $locale);

        return $this->runStep($user, $session, $messages, '', $locale, $step, $stepKey, $missing);
    }

    /**
     * @param  list<array{role: string, content?: string, content_type?: string, photo_url?: string}>  $messages
     * @param  array<string, mixed>  $step
     */
    private function runStep(
        User $user,
        AiOnboardingSession $session,
        array $messages,
        string $userMessage,
        string $locale,
        array $step,
        string $stepKey,
        array $missing,
    ): AiOnboardingStatusResource {
        $hardcoded = $step['hardcoded_messages'] ?? [];
        if (! is_array($hardcoded) || $hardcoded === []) {
            $this->markCompleted($session, $stepKey);

            return $this->advanceAfterStepCompleted(
                $user,
                $session->fresh(),
                $messages,
                $locale,
            );
        }

        $session = $this->resetStaleHardcodedProgress($session, $stepKey, $messages, $step, $locale);

        $progress = $session->hardcoded_progress ?? [];
        $current = (int) ($progress[$stepKey]['next_index'] ?? 0);
        $singleQuestion = OnboardingStepProgress::singleQuestionOnly($step) && ! $this->isAutoAdvance($step);
        $messageCount = $singleQuestion ? min(1, count($hardcoded)) : count($hardcoded);

        // Ignore yes/no acks meant for location confirm when this step never spoke yet.
        if (
            $current > 0
            && trim($userMessage) !== ''
            && $this->helpers->parseYesNo($userMessage) !== null
            && ! $this->hasSentStepContent($messages, $step, $locale)
        ) {
            $userMessage = '';
            $current = 0;
            $progress[$stepKey]['next_index'] = 0;
            unset($progress[$stepKey]['answers']);
        }

        // Record the answer that was just given (not applicable for auto-advance steps).
        if ($current > 0 && trim($userMessage) !== '' && ! $this->isAutoAdvance($step)) {
            $progress[$stepKey]['answers'][] = [
                'question_index' => $current - 1,
                'answer' => trim($userMessage),
            ];
        }

        if ($singleQuestion && ($progress[$stepKey]['answers'] ?? []) !== []) {
            $progress[$stepKey]['completed'] = true;
            OnboardingStepProgress::markAnswered($session, $stepKey);
            $session->update([
                'messages' => $messages,
                'hardcoded_progress' => $progress,
                'missing_requirements' => $this->requirements->computeMissingRequirements($user->fresh(), $session->fresh()),
            ]);

            return $this->advanceAfterStepCompleted(
                $user->fresh(),
                $session->fresh(),
                $messages,
                $locale,
            );
        }

        if ($current >= $messageCount) {
            if (! $this->hasSentStepContent($messages, $step, $locale)) {
                $current = 0;
                $progress[$stepKey]['next_index'] = 0;
                unset($progress[$stepKey]['answers']);
            } else {
                // All messages sent — mark completed; tag extraction runs in batch at onboarding end.
                $progress[$stepKey]['completed'] = true;
                $session->update([
                    'messages' => $messages,
                    'hardcoded_progress' => $progress,
                    'missing_requirements' => $this->requirements->computeMissingRequirements($user->fresh(), $session->fresh()),
                ]);

                return $this->advanceAfterStepCompleted(
                    $user->fresh(),
                    $session->fresh(),
                    $messages,
                    $locale,
                );
            }
        }

        // Skip blank rows (admin left content empty) so the client never gets an empty turn.
        while ($current < $messageCount) {
            $next = $hardcoded[$current];
            $content = trim((string) ($next['content_'.$locale] ?? $next['content_fa'] ?? $next['content_en'] ?? ''));
            if ($content !== '') {
                break;
            }
            $current++;
        }

        if ($current >= $messageCount) {
            $progress[$stepKey]['next_index'] = $current;
            $progress[$stepKey]['completed'] = true;
            $session->update([
                'messages' => $messages,
                'hardcoded_progress' => $progress,
                'missing_requirements' => $this->requirements->computeMissingRequirements($user->fresh(), $session->fresh()),
            ]);

            return $this->advanceAfterStepCompleted(
                $user->fresh(),
                $session->fresh(),
                $messages,
                $locale,
            );
        }

        $next = $hardcoded[$current];
        $content = trim((string) ($next['content_'.$locale] ?? $next['content_fa'] ?? $next['content_en'] ?? ''));
        $messages[] = ['role' => 'assistant', 'content' => $content];

        $progress[$stepKey]['next_index'] = $current + 1;
        $progress[$stepKey]['answers'] ??= [];

        $isLast = ($current + 1) >= $messageCount;

        // Auto-advance: mark completed immediately on the last message so the next
        // phase handler can be called in this same request.
        if ($isLast && $this->isAutoAdvance($step)) {
            $progress[$stepKey]['completed'] = true;
            $updatedMissing = $this->requirements->computeMissingRequirements($user->fresh(), $session->fresh());

            $session->update([
                'messages' => $messages,
                'hardcoded_progress' => $progress,
                'missing_requirements' => $updatedMissing,
            ]);

            return $this->bundleWithNextPhase($user, $session->fresh(), $messages, $content, $locale);
        }

        $session->update([
            'messages' => $messages,
            'hardcoded_progress' => $progress,
            'missing_requirements' => $missing,
        ]);

        return $this->statusResponder->build($session->fresh(), $user, $locale, $content);
    }

    /**
     * @param  list<array{role: string, content?: string, content_type?: string, photo_url?: string}>  $messages
     * @param  array<string, mixed>  $step
     */
    private function resetStaleHardcodedProgress(
        AiOnboardingSession $session,
        string $stepKey,
        array $messages,
        array $step,
        string $locale,
    ): AiOnboardingSession {
        $progress = $session->hardcoded_progress ?? [];
        $current = (int) ($progress[$stepKey]['next_index'] ?? 0);

        if ($current > 0 && ! $this->hasSentStepContent($messages, $step, $locale)) {
            $progress[$stepKey]['next_index'] = 0;
            unset($progress[$stepKey]['answers']);
            $session->update(['hardcoded_progress' => $progress]);

            return $session->fresh();
        }

        return $session;
    }

    /**
     * @param  list<array{role: string, content?: string, content_type?: string, photo_url?: string}>  $messages
     * @param  array<string, mixed>  $step
     */
    private function hasSentStepContent(array $messages, array $step, string $locale): bool
    {
        $hardcoded = $step['hardcoded_messages'] ?? [];
        if (! is_array($hardcoded) || $hardcoded === []) {
            return false;
        }

        $contents = [];
        foreach ($hardcoded as $row) {
            $content = trim((string) ($row['content_'.$locale] ?? $row['content_fa'] ?? $row['content_en'] ?? ''));
            if ($content !== '') {
                $contents[] = $content;
            }
        }

        if ($contents === []) {
            return false;
        }

        foreach ($messages as $message) {
            if (($message['role'] ?? '') !== 'assistant') {
                continue;
            }

            $content = trim((string) ($message['content'] ?? ''));
            if ($content !== '' && in_array($content, $contents, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Merge frozen session snapshot with the live admin step row so openings added
     * after session start (or blank snapshot rows) still emit copy.
     *
     * @param  list<array<string, mixed>>  $snapshot
     * @return array<string, mixed>|null
     */
    private function resolveStep(string $stepKey, array $snapshot): ?array
    {
        $snapshotStep = $this->stepRegistry->findInSnapshot($snapshot, $stepKey);
        $liveStep = $this->stepRegistry->findByKey($stepKey);

        if ($snapshotStep === null && $liveStep === null) {
            return null;
        }

        $step = $liveStep ?? $snapshotStep;
        if ($snapshotStep !== null && $liveStep !== null) {
            $step = array_merge($liveStep, $snapshotStep, [
                'hardcoded_messages' => $this->mergedHardcodedMessages($snapshotStep, $liveStep),
                'extraction_config' => $liveStep['extraction_config'] ?? $snapshotStep['extraction_config'] ?? [],
            ]);
        }

        return $step;
    }

    /**
     * @param  array<string, mixed>  $snapshotStep
     * @param  array<string, mixed>  $liveStep
     * @return list<array<string, mixed>>
     */
    private function mergedHardcodedMessages(array $snapshotStep, array $liveStep): array
    {
        $snapshotMessages = $snapshotStep['hardcoded_messages'] ?? [];
        $liveMessages = $liveStep['hardcoded_messages'] ?? [];

        if (! is_array($snapshotMessages) || $snapshotMessages === []) {
            return is_array($liveMessages) ? $liveMessages : [];
        }

        if (! is_array($liveMessages) || $liveMessages === []) {
            return $snapshotMessages;
        }

        foreach ($snapshotMessages as $row) {
            if (! is_array($row)) {
                continue;
            }

            $content = trim((string) ($row['content_fa'] ?? $row['content_en'] ?? ''));
            if ($content !== '') {
                return $snapshotMessages;
            }
        }

        return $liveMessages;
    }

    /**
     * @param  list<array<string, mixed>>  $snapshot
     * @return array<string, mixed>|null
     */
    private function firstPendingStep(array $snapshot, AiOnboardingSession $session): ?array
    {
        foreach ($snapshot as $step) {
            if (($step['kind'] ?? null) !== AiOnboardingStepKind::HardcodedMessage->value) {
                continue;
            }

            $key = (string) ($step['key'] ?? '');
            $progress = $session->hardcoded_progress ?? [];
            $completed = (bool) ($progress[$key]['completed'] ?? false);

            if (! $completed) {
                return $step;
            }
        }

        return null;
    }

    private function markCompleted(AiOnboardingSession $session, string $stepKey): void
    {
        $progress = $session->hardcoded_progress ?? [];
        $progress[$stepKey]['completed'] = true;
        $session->update(['hardcoded_progress' => $progress]);
    }

    /** @param  array<string, mixed>  $step */
    private function isAutoAdvance(array $step): bool
    {
        $config = $step['extraction_config'] ?? [];

        return is_array($config) && (bool) ($config['auto_advance'] ?? false);
    }

    /**
     * After a non-auto-advance step completes (user answered the last question), emit
     * the next phase opening so the client never receives an empty turn.
     *
     * @param  list<array{role: string, content?: string, content_type?: string, photo_url?: string}>  $messages
     */
    private function advanceAfterStepCompleted(
        User $user,
        AiOnboardingSession $session,
        array $messages,
        string $locale,
    ): AiOnboardingStatusResource {
        return $this->bundleWithNextPhase($user, $session, $messages, '', $locale);
    }

    /**
     * After an auto-advance step completes, look up the next phase. If it is a tag
     * phase, generate its first question immediately and return both messages in
     * pending_replies so the client can animate them sequentially.
     *
     * @param  list<array{role: string, content?: string, content_type?: string, photo_url?: string}>  $messages
     */
    private function bundleWithNextPhase(
        User $user,
        AiOnboardingSession $session,
        array $messages,
        string $transitionMessage,
        string $locale,
    ): AiOnboardingStatusResource {
        $missing = $this->requirements->computeMissingRequirements($user, $session);
        $nextPhase = $this->phaseResolver->resolve($missing, $session, $user);

        if (OnboardingPhase::isTagPhase($nextPhase)) {
            $snapshot = $this->stepRegistry->resolveStepsFor($session);
            $nextStepData = $this->stepRegistry->findInSnapshot($snapshot, $nextPhase);

            $desiredQuestion = $this->tagPhaseHandler->generateReply(
                $user,
                $session,
                $locale,
                'ask',
                $nextPhase,
                $messages,
                stepData: $nextStepData,
            );

            $messages[] = ['role' => 'assistant', 'content' => $desiredQuestion];
            $session->update(['messages' => $messages]);

            $pending = array_values(array_filter(
                [$transitionMessage, $desiredQuestion],
                static fn (string $s) => trim($s) !== '',
            ));

            return $this->statusResponder->build(
                $session->fresh(),
                $user,
                $locale,
                pendingReplies: $pending,
            );
        }

        if ($nextPhase === OnboardingPhase::PHOTO) {
            $intro = $this->copy->photoIntro($locale);
            $messages[] = ['role' => 'assistant', 'content' => $intro];
            $session->update(['messages' => $messages]);

            $pending = array_values(array_filter(
                [$transitionMessage, $intro],
                static fn (string $s) => trim($s) !== '',
            ));

            return $this->statusResponder->build(
                $session->fresh(),
                $user,
                $locale,
                pendingReplies: $pending,
            );
        }

        // Next hardcoded step: emit its opening in this same request.
        if (OnboardingPhaseResolver::isHardcodedPhase($nextPhase)) {
            $session->update(['messages' => $messages]);

            return $this->openForStepKey(
                $user,
                $session->fresh(),
                $messages,
                OnboardingPhaseResolver::hardcodedStepKey($nextPhase),
                $locale,
            );
        }

        if (trim($transitionMessage) !== '') {
            $session->update(['messages' => $messages]);

            return $this->statusResponder->build($session->fresh(), $user, $locale, $transitionMessage);
        }

        $session->update(['messages' => $messages]);

        return $this->statusResponder->build($session->fresh(), $user, $locale);
    }
}
