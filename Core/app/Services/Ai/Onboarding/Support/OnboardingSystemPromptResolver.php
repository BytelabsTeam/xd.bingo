<?php

namespace App\Services\Ai\Onboarding\Support;

use App\Enums\ProductSettingKey;
use App\Services\Settings\ProductSettingsService;

class OnboardingSystemPromptResolver
{
    public function __construct(
        private readonly ProductSettingsService $settings,
    ) {}

    public function resolve(string $type): string
    {
        $key = $this->settingKeyFor($type);
        $stored = $key !== null ? (string) $this->settings->get($key, '') : '';

        if (trim($stored) !== '') {
            return $stored;
        }

        return OnboardingStepDefaults::defaultSystemPrompt($type);
    }

    /**
     * Resolve and render a system prompt for the given type.
     *
     * @param  array<string, mixed>|null  $stepData  Unused; kept for call-site compatibility.
     * @param  array<string, mixed>  $context
     */
    public function renderForStep(
        string $type,
        ?array $stepData,
        string $locale,
        array $context,
    ): string {
        unset($stepData, $locale);

        return $this->render($this->resolve($type), $context);
    }

    /**
     * Render a template by substituting `{{key}}` placeholders. Arrays/objects become
     * JSON; scalars become strings; nulls become empty strings.
     *
     * @param  array<string, mixed>  $context
     */
    public function render(string $template, array $context): string
    {
        return preg_replace_callback(
            '/\{\{\s*([a-zA-Z0-9_]+)\s*\}\}/',
            function (array $match) use ($context): string {
                $key = $match[1];
                if (! array_key_exists($key, $context)) {
                    return $match[0];
                }

                return $this->stringify($context[$key]);
            },
            $template,
        ) ?? $template;
    }

    public function settingKeyFor(string $type): ?ProductSettingKey
    {
        return match ($type) {
            OnboardingStepDefaults::SYSTEM_PROMPT_LOCATION => ProductSettingKey::AiSystemPromptLocation,
            OnboardingStepDefaults::SYSTEM_PROMPT_EXTRACT_SELF_SOFT => ProductSettingKey::AiSystemPromptExtractSelfSoft,
            OnboardingStepDefaults::SYSTEM_PROMPT_EXTRACT_DESIRED_APPEARANCE => ProductSettingKey::AiSystemPromptExtractDesiredAppearance,
            OnboardingStepDefaults::SYSTEM_PROMPT_EXTRACT_DESIRED_SOFT => ProductSettingKey::AiSystemPromptExtractDesiredSoft,
            OnboardingStepDefaults::SYSTEM_PROMPT_PROFILE_TEXT_SELF_ANALYSIS => ProductSettingKey::AiSystemPromptProfileTextSelfAnalysis,
            OnboardingStepDefaults::SYSTEM_PROMPT_PROFILE_TEXT_DESIRED_ANALYSIS => ProductSettingKey::AiSystemPromptProfileTextDesiredAnalysis,
            default => null,
        };
    }

    private function stringify(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if (is_string($value)) {
            return $value;
        }
        if (is_scalar($value)) {
            return (string) $value;
        }

        $json = json_encode($value, JSON_UNESCAPED_UNICODE);

        return $json === false ? '' : $json;
    }
}
