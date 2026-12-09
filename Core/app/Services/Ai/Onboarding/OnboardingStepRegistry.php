<?php

namespace App\Services\Ai\Onboarding;

use App\Enums\AiOnboardingSessionKind;
use App\Enums\AiOnboardingStepKind;
use App\Enums\TagAssignmentType;
use App\Enums\TagType;
use App\Models\AiOnboardingSession;
use App\Models\AiOnboardingStep;
use App\Services\Ai\Onboarding\Support\OnboardingStepDefaults;
use Illuminate\Support\Facades\Cache;

/**
 * Resolves the static onboarding flow from code defaults, with DB overlays for
 * editable copy/config. New sessions use live merged steps (no snapshot write).
 * Legacy sessions with a non-empty `steps_snapshot` keep that frozen list until done.
 */
class OnboardingStepRegistry
{
    private const CACHE_KEY = 'ai_onboarding_steps:merged:v1';

    private const TAG_RESTART_SKIP_KINDS = [
        AiOnboardingStepKind::BaseDataDisplayName->value,
        AiOnboardingStepKind::BaseDataGender->value,
        AiOnboardingStepKind::BaseDataBirthDate->value,
        AiOnboardingStepKind::Location->value,
        AiOnboardingStepKind::LookingFor->value,
        AiOnboardingStepKind::Photo->value,
    ];

    /**
     * Merged flow for runtime: code structure + DB overlays (cached).
     *
     * @return list<array<string, mixed>>
     */
    public function mergedSteps(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, function (): array {
            $overlays = $this->dbOverlaysByKey();

            return array_values(array_filter(
                array_map(
                    fn (array $default) => $this->mergeStep($default, $overlays[$default['key']] ?? null),
                    OnboardingStepDefaults::defaultSteps(),
                ),
                fn (array $step) => (bool) ($step['enabled'] ?? true),
            ));
        });
    }

    /** @return list<array<string, mixed>> */
    public function all(): array
    {
        return $this->mergedSteps();
    }

    /** @return array<string, mixed>|null */
    public function findByKey(string $key): ?array
    {
        foreach ($this->mergedSteps() as $step) {
            if (($step['key'] ?? null) === $key) {
                return $step;
            }
        }

        return null;
    }

    public function flushCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function stepsForTagRestart(): array
    {
        return array_values(array_filter(
            $this->mergedSteps(),
            fn (array $step) => ! in_array((string) ($step['kind'] ?? ''), self::TAG_RESTART_SKIP_KINDS, true),
        ));
    }

    /**
     * Resolve active steps for a session.
     * Non-empty legacy `steps_snapshot` wins until that session completes.
     * Tag-restart sessions without a snapshot use the filtered static flow.
     * Otherwise use live merged code+DB steps.
     *
     * @return list<array<string, mixed>>
     */
    public function resolveStepsFor(?AiOnboardingSession $session): array
    {
        $snapshot = $session?->steps_snapshot;
        if (is_array($snapshot) && $snapshot !== []) {
            return $snapshot;
        }

        if ($session?->kind === AiOnboardingSessionKind::TagRestart) {
            return $this->stepsForTagRestart();
        }

        return $this->mergedSteps();
    }

    /**
     * @param  list<array<string, mixed>>|null  $snapshot
     * @return list<array<string, mixed>>
     */
    public function resolveSteps(?array $snapshot, ?AiOnboardingSession $session = null): array
    {
        if ($snapshot !== null && $snapshot !== []) {
            return $snapshot;
        }

        return $this->resolveStepsFor($session);
    }

    /**
     * @param  array<string, mixed>|null  $stepData
     */
    public function prompt(?array $stepData, string $field, string $locale, array $fallback = []): string
    {
        if ($stepData !== null) {
            $prompts = $stepData['prompts'] ?? [];
            if (isset($prompts[$field][$locale]) && is_string($prompts[$field][$locale]) && trim($prompts[$field][$locale]) !== '') {
                return $prompts[$field][$locale];
            }
        }

        if ($fallback !== [] && isset($fallback[$field][$locale])) {
            return (string) $fallback[$field][$locale];
        }

        $key = $stepData['key'] ?? null;
        if ($key !== null) {
            foreach (OnboardingStepDefaults::defaultSteps() as $default) {
                if ($default['key'] !== $key) {
                    continue;
                }
                $defaultPrompts = $default['prompts'] ?? [];
                if (isset($defaultPrompts[$field][$locale]) && is_string($defaultPrompts[$field][$locale])) {
                    return $defaultPrompts[$field][$locale];
                }
            }
        }

        return '';
    }

    /**
     * @param  list<array<string, mixed>>  $snapshot
     * @return array<string, mixed>|null
     */
    public function findInSnapshot(array $snapshot, string $key): ?array
    {
        foreach ($snapshot as $step) {
            if (($step['key'] ?? null) === $key) {
                return $step;
            }
        }

        return null;
    }

    /**
     * @param  list<array<string, mixed>>  $snapshot
     * @return array<string, mixed>|null
     */
    public function findByKind(array $snapshot, string $kind): ?array
    {
        foreach ($snapshot as $step) {
            if (($step['kind'] ?? null) === $kind) {
                return $step;
            }
        }

        return null;
    }

    /**
     * @param  list<array<string, mixed>>  $snapshot
     * @return list<array<string, mixed>>
     */
    public function tagCollectionSteps(array $snapshot, ?TagAssignmentType $assignment = null, ?TagType $type = null): array
    {
        $matches = [];

        foreach ($snapshot as $step) {
            if (($step['kind'] ?? null) !== AiOnboardingStepKind::TagCollection->value) {
                continue;
            }
            if ($assignment !== null && ($step['assignment_type'] ?? null) !== $assignment->value) {
                continue;
            }
            if ($type !== null) {
                $types = $step['tag_types'] ?? [];
                $legacy = $step['tag_type'] ?? null;
                $covers = (is_array($types) && in_array($type->value, $types, true))
                    || $legacy === $type->value;
                if (! $covers) {
                    continue;
                }
            }
            $matches[] = $step;
        }

        return $matches;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function dbOverlaysByKey(): array
    {
        $byKey = [];
        foreach (AiOnboardingStep::query()->get() as $step) {
            $byKey[$step->key] = [
                'id' => $step->id,
                'enabled' => (bool) $step->enabled,
                'title' => $step->title,
                'tag_type' => $step->tag_type?->value,
                'tag_types' => is_array($step->tag_types) ? $step->tag_types : [],
                'assignment_type' => $step->assignment_type?->value,
                'prompts' => $step->prompts ?? [],
                'hardcoded_messages' => $step->hardcoded_messages,
                'extraction_config' => $step->extraction_config,
            ];
        }

        return $byKey;
    }

    /**
     * @param  array<string, mixed>  $default
     * @param  array<string, mixed>|null  $overlay
     * @return array<string, mixed>
     */
    private function mergeStep(array $default, ?array $overlay): array
    {
        $merged = [
            'id' => $overlay['id'] ?? null,
            'key' => $default['key'],
            'kind' => $default['kind'],
            'enabled' => true,
            'title' => $default['title'] ?? null,
            'tag_type' => $default['tag_type'] ?? null,
            'tag_types' => $default['tag_types'] ?? [],
            'assignment_type' => $default['assignment_type'] ?? null,
            'single_question_only' => (bool) ($default['single_question_only'] ?? true),
            'sort_order' => (int) ($default['sort_order'] ?? 0),
            'prompts' => $default['prompts'] ?? [],
            'hardcoded_messages' => $default['hardcoded_messages'] ?? null,
            'extraction_config' => $default['extraction_config'] ?? null,
        ];

        if ($overlay === null) {
            return $merged;
        }

        if (array_key_exists('enabled', $overlay)) {
            $merged['enabled'] = (bool) $overlay['enabled'];
        }

        foreach (['tag_type', 'assignment_type'] as $field) {
            if (array_key_exists($field, $overlay) && $overlay[$field] !== null) {
                $merged[$field] = $overlay[$field];
            }
        }

        if (isset($overlay['tag_types']) && is_array($overlay['tag_types']) && $overlay['tag_types'] !== []) {
            $merged['tag_types'] = $overlay['tag_types'];
        }

        $merged['title'] = $this->preferNonEmpty(
            $overlay['title'] ?? null,
            $merged['title'] ?? null,
        );
        $merged['prompts'] = $this->mergeLocaleMap($merged['prompts'] ?? [], $overlay['prompts'] ?? []);
        $merged['hardcoded_messages'] = $this->preferNonEmpty(
            $overlay['hardcoded_messages'] ?? null,
            $merged['hardcoded_messages'] ?? null,
        );
        $merged['extraction_config'] = $this->mergeExtractionConfig(
            is_array($merged['extraction_config'] ?? null) ? $merged['extraction_config'] : [],
            is_array($overlay['extraction_config'] ?? null) ? $overlay['extraction_config'] : null,
        );

        return $merged;
    }

    /**
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $overlay
     * @return array<string, mixed>
     */
    private function mergeLocaleMap(array $base, array $overlay): array
    {
        foreach ($overlay as $field => $value) {
            if ($field === 'groups' && is_array($value)) {
                $baseGroups = is_array($base['groups'] ?? null) ? $base['groups'] : [];
                foreach ($value as $groupKey => $groupValue) {
                    if (! is_array($groupValue)) {
                        continue;
                    }
                    $existing = is_array($baseGroups[$groupKey] ?? null) ? $baseGroups[$groupKey] : [];
                    $baseGroups[$groupKey] = $this->mergeLocaleMap($existing, $groupValue);
                }
                $base['groups'] = $baseGroups;

                continue;
            }

            if (! is_array($value)) {
                if (is_string($value) && trim($value) !== '') {
                    $base[$field] = $value;
                }

                continue;
            }

            $existing = is_array($base[$field] ?? null) ? $base[$field] : [];
            foreach ($value as $locale => $text) {
                if (is_string($text) && trim($text) !== '') {
                    $existing[$locale] = $text;
                }
            }
            $base[$field] = $existing;
        }

        return $base;
    }

    /**
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>|null  $overlay
     * @return array<string, mixed>|null
     */
    private function mergeExtractionConfig(array $base, ?array $overlay): ?array
    {
        if ($overlay === null) {
            return $base === [] ? null : $base;
        }

        return array_replace($base, $overlay);
    }

    private function preferNonEmpty(mixed $overlay, mixed $fallback): mixed
    {
        if ($overlay === null || $overlay === [] || $overlay === '') {
            return $fallback;
        }

        return $overlay;
    }
}
