<?php

namespace App\Services\Ai\Onboarding\Support;

use App\Models\AiOnboardingSession;

final class OnboardingStepProgress
{
    public static function isAnswered(AiOnboardingSession $session, string $stepKey): bool
    {
        $progress = $session->hardcoded_progress ?? [];

        return ($progress[$stepKey]['answered'] ?? false) === true;
    }

    public static function markAnswered(AiOnboardingSession $session, string $stepKey, ?string $answer = null): void
    {
        $progress = $session->hardcoded_progress ?? [];
        $entry = array_merge($progress[$stepKey] ?? [], ['answered' => true]);
        $trimmed = trim((string) $answer);
        if ($trimmed !== '') {
            $entry['answer'] = $trimmed;
        }
        $progress[$stepKey] = $entry;
        $session->update(['hardcoded_progress' => $progress]);
    }

    /** @param  array<string, mixed>|null  $stepData */
    public static function singleQuestionOnly(?array $stepData): bool
    {
        return $stepData !== null && ($stepData['single_question_only'] ?? false) === true;
    }

    /**
     * @param  list<array<string, mixed>>  $snapshot
     */
    public static function isSingleQuestionExhausted(
        array $snapshot,
        ?AiOnboardingSession $session,
        string $stepKey,
    ): bool {
        if ($session === null) {
            return false;
        }

        foreach ($snapshot as $step) {
            if (($step['key'] ?? null) !== $stepKey) {
                continue;
            }

            return self::singleQuestionOnly($step) && self::isAnswered($session, $stepKey);
        }

        return false;
    }
}
