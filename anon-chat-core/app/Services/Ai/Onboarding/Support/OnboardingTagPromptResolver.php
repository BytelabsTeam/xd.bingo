<?php

namespace App\Services\Ai\Onboarding\Support;

final class OnboardingTagPromptResolver
{
    /**
     * @param  array<string, mixed>|null  $stepData
     */
    public function askForStep(?array $stepData, string $stepKey, string $locale): string
    {
        $fromStep = $this->promptFromStepData($stepData, $locale);
        if ($fromStep !== '') {
            return $fromStep;
        }

        $fromDefaults = $this->promptFromDefaults($stepKey, $locale);
        if ($fromDefaults !== '') {
            return $fromDefaults;
        }

        return $this->fallbackQuestion($locale);
    }

    /**
     * @param  array<string, mixed>|null  $stepData
     */
    public function reply(
        string $mode,
        string $targetPhase,
        ?array $stepData,
        string $locale,
        string $transitionKind = 'none',
    ): string {
        if ($transitionKind === 'self_to_desired') {
            $transition = $this->selfToDesiredTransition($locale);

            return trim($transition.' '.$this->askForStep($stepData, $targetPhase, $locale));
        }

        return $this->askForStep($stepData, $targetPhase, $locale);
    }

    /** @param  array<string, mixed>|null  $stepData */
    private function promptFromStepData(?array $stepData, string $locale): string
    {
        if ($stepData === null) {
            return '';
        }

        $prompts = $stepData['prompts'] ?? [];
        if (! is_array($prompts)) {
            return '';
        }

        $ask = $prompts['ask'] ?? [];
        if (! is_array($ask)) {
            return '';
        }

        $content = trim((string) ($ask[$locale] ?? $ask['fa'] ?? $ask['en'] ?? ''));

        return $content;
    }

    private function promptFromDefaults(string $stepKey, string $locale): string
    {
        $defaults = OnboardingStepDefaults::defaultTagBlockAskPrompts();
        $ask = $defaults[$stepKey] ?? null;
        if (! is_array($ask)) {
            return '';
        }

        return trim((string) ($ask[$locale] ?? $ask['fa'] ?? $ask['en'] ?? ''));
    }

    private function selfToDesiredTransition(string $locale): string
    {
        return $locale === 'fa'
            ? 'خوب! حالا می‌خوام بدونم توی یه پارتنر دنبال چی می‌گردی 🌟'
            : 'Great! Now let\'s talk about what you\'re looking for in a partner 🌟';
    }

    private function fallbackQuestion(string $locale): string
    {
        return $locale === 'fa'
            ? 'یه چیزی درباره خودت بگو — چی دوست داری، چی برات مهمه؟'
            : 'Tell me a bit about yourself — what do you enjoy or value most?';
    }
}
