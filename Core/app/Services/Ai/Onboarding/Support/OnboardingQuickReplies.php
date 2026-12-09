<?php

namespace App\Services\Ai\Onboarding\Support;

use App\Models\AiOnboardingSession;
use App\Services\Ai\Onboarding\OnboardingPhaseResolver;
use App\Services\Ai\Onboarding\OnboardingStepRegistry;

/**
 * Resolves `AiOnboardingStatus.quick_replies` for the active turn.
 *
 * Location confirm always uses yes/no. Hardcoded ack steps may advertise
 * tokens via `extraction_config.quick_replies` (e.g. `["ok"]` → client shows باشه).
 */
final class OnboardingQuickReplies
{
    /** @var list<string> */
    public const ALLOWED_TOKENS = ['yes', 'no', 'ok'];

    public function __construct(
        private readonly OnboardingStepRegistry $stepRegistry,
    ) {}

    /**
     * @return list<string>
     */
    public function forStatus(
        bool $awaitingLocationConfirmation,
        ?string $conversationPhase,
        ?AiOnboardingSession $session,
    ): array {
        if ($awaitingLocationConfirmation) {
            return ['yes', 'no'];
        }

        if ($session === null || $conversationPhase === null) {
            return [];
        }

        if (! OnboardingPhaseResolver::isHardcodedPhase($conversationPhase)) {
            return [];
        }

        $stepKey = OnboardingPhaseResolver::hardcodedStepKey($conversationPhase);
        if ($stepKey === '') {
            return [];
        }

        $progress = is_array($session->hardcoded_progress) ? $session->hardcoded_progress : [];
        $stepProgress = is_array($progress[$stepKey] ?? null) ? $progress[$stepKey] : [];

        if (($stepProgress['completed'] ?? false) === true) {
            return [];
        }

        // Message must already be open (next_index advanced after send) before offering replies.
        if ((int) ($stepProgress['next_index'] ?? 0) <= 0) {
            return [];
        }

        $step = $this->resolveStep($session, $stepKey);
        if ($step === null) {
            return [];
        }

        $config = is_array($step['extraction_config'] ?? null) ? $step['extraction_config'] : [];
        if ((bool) ($config['auto_advance'] ?? false)) {
            return [];
        }

        $configured = $config['quick_replies'] ?? null;
        if (! is_array($configured) || $configured === []) {
            return [];
        }

        return $this->normalize($configured);
    }

    /**
     * @param  list<mixed>  $tokens
     * @return list<string>
     */
    public function normalize(array $tokens): array
    {
        $allowed = array_fill_keys(self::ALLOWED_TOKENS, true);
        $out = [];

        foreach ($tokens as $token) {
            if (! is_string($token)) {
                continue;
            }
            $normalized = strtolower(trim($token));
            if ($normalized === '' || ! isset($allowed[$normalized])) {
                continue;
            }
            if (! in_array($normalized, $out, true)) {
                $out[] = $normalized;
            }
        }

        return $out;
    }

    /**
     * Prefer live admin config so migrations/admin edits apply to in-flight sessions.
     *
     * @return array<string, mixed>|null
     */
    private function resolveStep(AiOnboardingSession $session, string $stepKey): ?array
    {
        $live = $this->stepRegistry->findByKey($stepKey);
        if ($live !== null) {
            return $live;
        }

        $snapshot = is_array($session->steps_snapshot) ? $session->steps_snapshot : [];

        return $this->stepRegistry->findInSnapshot($snapshot, $stepKey);
    }
}
