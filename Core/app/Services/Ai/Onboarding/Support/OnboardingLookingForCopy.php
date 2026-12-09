<?php

namespace App\Services\Ai\Onboarding\Support;

use App\Enums\LookingFor;

/**
 * Copy + chip payload for the looking_for onboarding step.
 */
final class OnboardingLookingForCopy
{
    public const STEP_KEY = 'looking_for';

    /**
     * @return array{fa: string, en: string}
     */
    public static function ask(): array
    {
        return [
            'fa' => 'توی این اپ دنبال چی می‌گردی؟',
            'en' => 'What are you looking for in this app?',
        ];
    }

    /**
     * @return array{fa: string, en: string}
     */
    public static function invalid(): array
    {
        return [
            'fa' => 'یکی از گزینه‌ها رو انتخاب کن.',
            'en' => 'Please pick one of the options.',
        ];
    }

    /**
     * @return array{
     *     selection_mode: string,
     *     min_selections: int,
     *     max_selections: int,
     *     free_text_allowed: bool,
     *     options: list<array{id: string, label: string}>
     * }
     */
    public static function optionsPayload(string $locale): array
    {
        $options = [];
        foreach (LookingFor::cases() as $case) {
            $options[] = [
                'id' => $case->value,
                'label' => $case->label($locale),
            ];
        }

        return [
            'selection_mode' => 'single',
            'min_selections' => 1,
            'max_selections' => 1,
            'free_text_allowed' => false,
            'options' => $options,
        ];
    }

    /**
     * @param  array<string, mixed>|null  $localized
     * @param  array{fa: string, en: string}  $fallback
     */
    public static function localize(?array $localized, array $fallback, string $locale): string
    {
        $normalized = str_starts_with(strtolower($locale), 'en') ? 'en' : 'fa';
        $fromStep = is_array($localized) ? trim((string) ($localized[$normalized] ?? '')) : '';

        if ($fromStep !== '') {
            return $fromStep;
        }

        return $fallback[$normalized];
    }
}
