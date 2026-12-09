<?php

use App\Enums\AiOnboardingStepKind;
use App\Enums\TagAssignmentType;
use App\Enums\TagType;
use App\Models\AiOnboardingStep;
use App\Services\Ai\Onboarding\OnboardingStepRegistry;
use App\Services\Ai\Onboarding\Support\OnboardingAppearanceGroupCopy;
use Illuminate\Database\Migrations\Migration;

/**
 * Reposition self_appearance after location (or after a location→tags hardcoded bridge),
 * fixing installs where resolveSortOrder landed it after self_to_desired_transition.
 */
return new class extends Migration
{
    public function up(): void
    {
        $step = AiOnboardingStep::query()
            ->where('key', OnboardingAppearanceGroupCopy::STEP_KEY)
            ->where('kind', AiOnboardingStepKind::OwnTagAppearance->value)
            ->first();

        if ($step === null) {
            return;
        }

        $target = $this->resolveTargetSortOrder();

        $step->update([
            'sort_order' => $target,
            'enabled' => true,
        ]);

        app(OnboardingStepRegistry::class)->flushCache();
    }

    public function down(): void
    {
        // Non-destructive: leave current sort_order in place.
    }

    private function resolveTargetSortOrder(): int
    {
        $appearanceSelf = AiOnboardingStep::query()
            ->where('kind', AiOnboardingStepKind::TagCollection->value)
            ->where('assignment_type', TagAssignmentType::Self->value)
            ->orderBy('sort_order')
            ->get()
            ->first(fn (AiOnboardingStep $candidate): bool => $this->isAppearanceOnlySelfStep($candidate));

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

        $bridge = AiOnboardingStep::query()
            ->where('kind', AiOnboardingStepKind::HardcodedMessage->value)
            ->where('enabled', true)
            ->where('sort_order', '>', $locationSort)
            ->where('sort_order', '<', $tagCeiling)
            ->orderBy('sort_order')
            ->first();

        if ($bridge !== null) {
            return (int) $bridge->sort_order + 5;
        }

        return $locationSort + 5;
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
};
