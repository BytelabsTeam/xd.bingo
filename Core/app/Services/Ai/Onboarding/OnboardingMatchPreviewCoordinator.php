<?php

namespace App\Services\Ai\Onboarding;

use App\Enums\AiOnboardingStepKind;
use App\Http\Resources\AiOnboardingStatusResource;
use App\Models\AiOnboardingSession;
use App\Models\User;
use App\Services\Ai\AiOnboardingRequirementsService;
use App\Services\Ai\Onboarding\Support\OnboardingPhase;
use App\Services\Ai\Onboarding\Support\OnboardingPromptCopy;
use App\Services\Ai\Onboarding\Support\OnboardingStepProgress;

/**
 * Drives the post-photo match-preview step: it freezes a handful of real,
 * diversified random sample profiles, shows the editable estimate, then collects
 * the user's like/dislike feedback. Reactions are stored only — Desired tags are
 * chosen later by catalog-select LLM (Desired Appearance + Desired soft) using
 * this feedback as evidence. single_question_only does not affect completion —
 * every shown candidate must be rated.
 */
class OnboardingMatchPreviewCoordinator
{
    public function __construct(
        private readonly OnboardingMatchPreviewCandidateSelector $candidateSelector,
        private readonly AiOnboardingRequirementsService $requirements,
        private readonly OnboardingPhaseResolver $phaseResolver,
        private readonly OnboardingPromptCopy $copy,
        private readonly OnboardingStatusResponder $statusResponder,
        private readonly OnboardingStepRegistry $stepRegistry,
    ) {}

    /**
     * Build the sample list and intro messages once the user reaches the
     * match-preview phase. Idempotent: does nothing if already prepared.
     */
    public function prepareIfNeeded(User $user, AiOnboardingSession $session, string $locale): void
    {
        if ($user->onboarding_completed) {
            return;
        }

        if (is_array($session->match_feedback) && $session->match_feedback !== []) {
            $existing = $session->match_feedback;
            $canRetryEmptyPool = ($existing['no_candidates'] ?? false) === true
                && ($existing['completed'] ?? false) !== true
                && ($existing['candidates'] ?? []) === [];

            if (! $canRetryEmptyPool) {
                return;
            }
        }

        $missing = $this->requirements->computeMissingRequirements($user, $session);
        if ($this->phaseResolver->resolve($missing, $session, $user) !== OnboardingPhase::MATCH_PREVIEW) {
            return;
        }

        $count = $this->requirements->matchPreviewCandidateCount($session);
        $selected = $this->candidateSelector->select($user, $count);
        $candidates = $selected
            ->map(static fn (User $candidate): array => [
                'user_id' => $candidate->id,
            ])
            ->all();

        $messages = $session->messages ?? [];

        if ($session->nearby_match_estimate === null) {
            $estimate = random_int(100, 2000);
            $session->nearby_match_estimate = $estimate;
            $messages[] = ['role' => 'assistant', 'content' => $this->copy->nearbyMatch($estimate, $locale)];
        }

        if ($candidates === []) {
            // No sample profiles right now — keep the step open so the client can
            // show the estimate and let the user continue via /messages.
            $feedback = [
                'candidates' => [],
                'entries' => [],
                'current_index' => 0,
                'completed' => false,
                'no_candidates' => true,
            ];
        } else {
            $this->candidateSelector->recordImpressions(
                $user,
                $selected->map(static fn (User $candidate): int => (int) $candidate->id)->all(),
            );
            $messages[] = ['role' => 'assistant', 'content' => $this->copy->matchSamplesIntro($locale)];
            $feedback = [
                'candidates' => $candidates,
                'entries' => [],
                'current_index' => 0,
                'completed' => false,
            ];
        }

        $session->match_feedback = $feedback;
        $session->messages = $messages;
        $session->save();

        $session->update([
            'missing_requirements' => $this->requirements->computeMissingRequirements($user, $session->fresh()),
        ]);
    }

    /**
     * Record one like/dislike reaction. Desired tags are NOT mutated here —
     * feedback is evidence for the later Desired Appearance / Desired soft extract.
     * Completes only after every shown candidate is rated.
     */
    public function submitFeedback(
        User $user,
        AiOnboardingSession $session,
        int $candidateId,
        bool $liked,
        string $reason,
        string $locale,
    ): AiOnboardingStatusResource {
        $feedback = is_array($session->match_feedback) ? $session->match_feedback : [];

        if (($feedback['completed'] ?? false) === true) {
            return $this->statusResponder->build($session, $user, $locale);
        }

        $candidates = is_array($feedback['candidates'] ?? null) ? $feedback['candidates'] : [];
        $validIds = array_map(static fn (array $c): int => (int) ($c['user_id'] ?? 0), $candidates);

        if (! in_array($candidateId, $validIds, true)) {
            // Ignore unknown candidate ids — just return current state.
            return $this->statusResponder->build($session, $user, $locale);
        }

        $entries = is_array($feedback['entries'] ?? null) ? $feedback['entries'] : [];

        // De-duplicate: one entry per candidate (last write wins).
        $entries = array_values(array_filter(
            $entries,
            static fn (array $e): bool => (int) ($e['candidate_id'] ?? 0) !== $candidateId,
        ));
        $entries[] = [
            'candidate_id' => $candidateId,
            'liked' => $liked,
            'reason' => $reason,
        ];

        $feedback['entries'] = $entries;
        $feedback['current_index'] = count($entries);

        $lastReply = null;
        $matchPreviewStep = $this->matchPreviewStep($session);
        $allCandidatesRated = count($entries) >= count($candidates) && $candidates !== [];

        if ($allCandidatesRated) {
            $feedback['completed'] = true;
            if ($matchPreviewStep !== null) {
                OnboardingStepProgress::markAnswered($session, (string) $matchPreviewStep['key']);
            }
            $lastReply = $this->copy->matchPreviewFollowup($locale);
            $messages = $session->messages ?? [];
            $messages[] = ['role' => 'assistant', 'content' => $lastReply];
            $session->messages = $messages;
        }

        $session->match_feedback = $feedback;
        $session->save();

        $user->refresh()->load(['profilePhotos', 'tags', 'province.country']);
        $session->update([
            'missing_requirements' => $this->requirements->computeMissingRequirements($user, $session->fresh()),
        ]);

        return $this->statusResponder->build($session->fresh(), $user, $locale, $lastReply);
    }

    /**
     * When the candidate pool is empty the user still sees the estimate in chat.
     * A free-text turn in match_preview completes the step and sends the follow-up.
     */
    public function completeEmptyPoolIfApplicable(
        User $user,
        AiOnboardingSession $session,
        string $locale,
    ): ?string {
        $feedback = is_array($session->match_feedback) ? $session->match_feedback : [];

        if (($feedback['no_candidates'] ?? false) !== true || ($feedback['completed'] ?? false) === true) {
            return null;
        }

        $matchPreviewStep = $this->matchPreviewStep($session);
        if ($matchPreviewStep !== null) {
            OnboardingStepProgress::markAnswered($session, (string) $matchPreviewStep['key']);
        }

        $followup = $this->copy->matchPreviewFollowup($locale);
        $messages = $session->messages ?? [];
        $messages[] = ['role' => 'assistant', 'content' => $followup];

        $feedback['completed'] = true;
        $session->match_feedback = $feedback;
        $session->messages = $messages;
        $session->save();

        $user->refresh()->load(['profilePhotos', 'tags', 'province.country']);
        $session->update([
            'missing_requirements' => $this->requirements->computeMissingRequirements($user, $session->fresh()),
        ]);

        return $followup;
    }

    /** @return array<string, mixed>|null */
    private function matchPreviewStep(AiOnboardingSession $session): ?array
    {
        $snapshot = $this->stepRegistry->resolveStepsFor($session);

        return $this->stepRegistry->findByKind($snapshot, AiOnboardingStepKind::MatchPreview->value);
    }
}
