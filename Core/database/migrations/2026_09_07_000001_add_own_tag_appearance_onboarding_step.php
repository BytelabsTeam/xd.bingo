<?php

use App\Enums\AiOnboardingStepKind;
use App\Enums\TagAssignmentType;
use App\Enums\TagType;
use App\Models\AiOnboardingStep;
use App\Services\Ai\Onboarding\OnboardingStepRegistry;
use App\Services\Ai\Onboarding\Support\OnboardingAppearanceGroupCopy;
use Illuminate\Database\Migrations\Migration;

/**
 * Insert deterministic Self Appearance own-tag step in place of conversational
 * Self+Appearance tag_collection rows. Leaves hardcoded transitions (e.g.
 * startConversionAfterLocation) and Desired Appearance steps untouched.
 */
return new class extends Migration
{
    public function up(): void
    {
        $sortOrder = $this->resolveSortOrder();
        $defaults = $this->defaultStepPayload($sortOrder);

        $existing = AiOnboardingStep::query()
            ->where('key', OnboardingAppearanceGroupCopy::STEP_KEY)
            ->first();

        if ($existing === null) {
            AiOnboardingStep::query()->create($defaults);
        } else {
            $update = [
                'kind' => AiOnboardingStepKind::OwnTagAppearance->value,
                'enabled' => true,
                'assignment_type' => TagAssignmentType::Self->value,
                'sort_order' => $existing->sort_order > 0 ? $existing->sort_order : $sortOrder,
            ];
            if (\Illuminate\Support\Facades\Schema::hasColumn('ai_onboarding_steps', 'single_question_only')) {
                $update['single_question_only'] = false;
            }
            $existing->update($update);
        }

        $this->disableSelfAppearanceTagCollections();

        app(OnboardingStepRegistry::class)->flushCache();
    }

    public function down(): void
    {
        AiOnboardingStep::query()
            ->where('key', OnboardingAppearanceGroupCopy::STEP_KEY)
            ->where('kind', AiOnboardingStepKind::OwnTagAppearance->value)
            ->delete();

        AiOnboardingStep::query()
            ->where('kind', AiOnboardingStepKind::TagCollection->value)
            ->where('assignment_type', TagAssignmentType::Self->value)
            ->where('enabled', false)
            ->each(function (AiOnboardingStep $step): void {
                if (! $this->isAppearanceOnlySelfStep($step)) {
                    return;
                }

                $step->update(['enabled' => true]);
            });

        app(OnboardingStepRegistry::class)->flushCache();
    }

    private function resolveSortOrder(): int
    {
        $appearanceSelf = AiOnboardingStep::query()
            ->where('kind', AiOnboardingStepKind::TagCollection->value)
            ->where('assignment_type', TagAssignmentType::Self->value)
            ->where('enabled', true)
            ->orderBy('sort_order')
            ->get()
            ->first(fn (AiOnboardingStep $step): bool => $this->isAppearanceOnlySelfStep($step));

        if ($appearanceSelf !== null) {
            return (int) $appearanceSelf->sort_order;
        }

        $location = AiOnboardingStep::query()->where('key', 'location')->first();
        $locationSort = $location !== null ? (int) $location->sort_order : 40;

        $firstTagCollectionAfterLocation = AiOnboardingStep::query()
            ->where('kind', AiOnboardingStepKind::TagCollection->value)
            ->where('enabled', true)
            ->where('sort_order', '>', $locationSort)
            ->orderBy('sort_order')
            ->first();

        $tagCeiling = $firstTagCollectionAfterLocation !== null
            ? (int) $firstTagCollectionAfterLocation->sort_order
            : PHP_INT_MAX;

        // Prefer a hardcoded bridge immediately after location (e.g. startConversionAfterLocation),
        // but never jump past the first tag_collection (avoids landing after self_to_desired_transition).
        $afterLocationHardcoded = AiOnboardingStep::query()
            ->where('kind', AiOnboardingStepKind::HardcodedMessage->value)
            ->where('enabled', true)
            ->where('sort_order', '>', $locationSort)
            ->where('sort_order', '<', $tagCeiling)
            ->orderBy('sort_order')
            ->first();

        if ($afterLocationHardcoded !== null) {
            return (int) $afterLocationHardcoded->sort_order + 5;
        }

        return $locationSort + 5;
    }

    private function disableSelfAppearanceTagCollections(): void
    {
        AiOnboardingStep::query()
            ->where('kind', AiOnboardingStepKind::TagCollection->value)
            ->where('assignment_type', TagAssignmentType::Self->value)
            ->where('enabled', true)
            ->each(function (AiOnboardingStep $step): void {
                if (! $this->isAppearanceOnlySelfStep($step)) {
                    return;
                }

                $step->update(['enabled' => false]);
            });
    }

    private function isAppearanceOnlySelfStep(AiOnboardingStep $step): bool
    {
        $types = $step->tag_types;
        if (is_array($types) && $types !== []) {
            $normalized = array_values(array_unique(array_map('strval', $types)));

            return $normalized === [TagType::Appearance->value];
        }

        return (string) ($step->tag_type?->value ?? $step->tag_type ?? '') === TagType::Appearance->value;
    }

    /**
     * @return array<string, mixed>
     */
    private function defaultStepPayload(int $sortOrder): array
    {
        $payload = [
            'key' => OnboardingAppearanceGroupCopy::STEP_KEY,
            'kind' => AiOnboardingStepKind::OwnTagAppearance->value,
            'tag_type' => null,
            'tag_types' => [],
            'assignment_type' => TagAssignmentType::Self->value,
            'enabled' => true,
            'sort_order' => $sortOrder,
            'prompts' => [
                'intro' => OnboardingAppearanceGroupCopy::intro(),
                'groups' => OnboardingAppearanceGroupCopy::defaultGroupPrompts(),
                'invalid' => OnboardingAppearanceGroupCopy::invalidSelection(),
                'wrap_up' => OnboardingAppearanceGroupCopy::wrapUp(),
            ],
            'ai_instructions' => null,
            'system_prompts' => null,
            'hardcoded_messages' => null,
            'extraction_config' => null,
        ];

        if (\Illuminate\Support\Facades\Schema::hasColumn('ai_onboarding_steps', 'single_question_only')) {
            $payload['single_question_only'] = false;
        }

        return $payload;
    }
};
