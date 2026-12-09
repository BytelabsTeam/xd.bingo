<?php

namespace App\Services\Ai\Onboarding\Support;

use App\Models\AiOnboardingSession;
use App\Models\User;
use App\Services\Ai\Onboarding\OnboardingStepRegistry;

class OnboardingPromptCopy
{
    public function __construct(
        private readonly OnboardingStepRegistry $stepRegistry,
    ) {}

    public function opening(User $user, string $locale): string
    {
        $name = $user->display_name;
        $defaults = OnboardingStepDefaults::defaultOpening();

        if ($name === null || trim($name) === '') {
            return $locale === 'fa'
                ? $defaults['fa_unknown']
                : $defaults['en_unknown'];
        }

        $template = $locale === 'fa' ? $defaults['fa_known'] : $defaults['en_known'];

        return str_replace('{{name}}', $name, $template);
    }

    public function tagRestartOpening(User $user, string $locale): string
    {
        $name = $user->display_name;
        $defaults = OnboardingStepDefaults::defaultTagRestartOpening();

        if ($name === null || trim($name) === '') {
            return $locale === 'fa'
                ? $defaults['fa_unknown']
                : $defaults['en_unknown'];
        }

        $template = $locale === 'fa' ? $defaults['fa_known'] : $defaults['en_known'];

        return str_replace('{{name}}', $name, $template);
    }

    public function photoIntro(string $locale): string
    {
        return $this->step('photo', 'intro', $locale);
    }

    public function photoRemind(string $locale): string
    {
        return $this->step('photo', 'remind', $locale);
    }

    /** Soft nudge when a tag turn is only «باشه» / ok / yes-no. */
    public function tagAckRejected(string $locale): string
    {
        return $locale === 'fa'
            ? 'لطفاً از گزینه‌ها انتخاب کن یا خودت جواب بده — فقط «باشه» کافی نیست 😊'
            : 'Please pick from the options or write your own answer — “OK” alone isn’t enough 😊';
    }

    public function photoFaceOk(string $locale): string
    {
        return $this->step('photo', 'face_ok', $locale);
    }

    public function photoSaved(string $locale): string
    {
        return $this->step('photo', 'saved', $locale);
    }

    public function photoNoFace(string $locale): string
    {
        return $this->step('photo', 'no_face', $locale);
    }

    public function nearbyMatch(int $estimate, string $locale): string
    {
        $template = $this->step('match_preview', 'estimate', $locale);

        return str_replace('{{estimate}}', (string) $estimate, $template);
    }

    public function matchPreviewFollowup(string $locale): string
    {
        return $this->step('match_preview', 'followup', $locale);
    }

    public function matchSamplesIntro(string $locale): string
    {
        return $this->step('match_preview', 'samples_intro', $locale);
    }

    public function matchFeedbackWhy(string $locale): string
    {
        return $this->step('match_preview', 'feedback_why', $locale);
    }

    public function locationRetry(string $locale): string
    {
        return $this->step('location', 'reask', $locale);
    }

    public function locationNotUnderstood(string $locale): string
    {
        return $this->step('location', 'not_understood', $locale);
    }

    public function locationDeclined(string $locale): string
    {
        return $this->step('location', 'declined', $locale);
    }

    public function locationInvalid(string $locale): string
    {
        return $this->step('location', 'invalid', $locale);
    }

    public function behaviorWrapUp(string $locale): string
    {
        return $this->step('behavior_synthesis', 'wrap_up', $locale);
    }

    public function askDisplayName(string $locale): string
    {
        return $this->step('base_data_display_name', 'ask', $locale);
    }

    public function askGender(string $locale): string
    {
        return $this->step('base_data_gender', 'ask', $locale);
    }

    public function askBirthDate(string $locale): string
    {
        return $this->step('base_data_birth_date', 'ask', $locale);
    }

    public function genderNotUnderstood(string $locale): string
    {
        return $this->step('base_data_gender', 'error', $locale);
    }

    public function birthDateInvalid(string $locale): string
    {
        return $this->step('base_data_birth_date', 'error', $locale);
    }

    public function displayNameInvalid(string $locale): string
    {
        return $this->step('base_data_display_name', 'error', $locale);
    }

    public function transitionToLocation(string $locale): string
    {
        $configured = $this->step('location', 'ask', $locale);
        if ($configured !== '') {
            return $configured;
        }

        $defaults = OnboardingStepDefaults::defaultTransitionToLocation();

        return $defaults[$locale] ?? $defaults['en'];
    }

    public function confirmFollowup(string $locale): string
    {
        return $this->step('confirm', 'followup', $locale);
    }

    public function completionCelebration(string $locale): string
    {
        return $this->step('confirm', 'celebrate', $locale);
    }

    /**
     * Prefer a legacy session-snapshotted prompt when present so mid-flight users
     * keep their original copy. Otherwise use live merged registry + code defaults.
     */
    public function fromSession(
        ?AiOnboardingSession $session,
        string $stepKey,
        string $field,
        string $locale,
    ): string {
        if ($session !== null) {
            $step = $this->stepRegistry->findInSnapshot(
                $this->stepRegistry->resolveStepsFor($session),
                $stepKey,
            );
            if ($step !== null) {
                $value = $this->stepRegistry->prompt($step, $field, $locale);
                if ($value !== '') {
                    return $value;
                }
            }
        }

        return $this->step($stepKey, $field, $locale);
    }

    private function step(string $stepKey, string $field, string $locale): string
    {
        $live = $this->stepRegistry->findByKey($stepKey);
        if ($live !== null) {
            $value = $this->stepRegistry->prompt($live, $field, $locale);
            if ($value !== '') {
                return $value;
            }
        }

        return $this->stepRegistry->prompt(['key' => $stepKey], $field, $locale);
    }
}
