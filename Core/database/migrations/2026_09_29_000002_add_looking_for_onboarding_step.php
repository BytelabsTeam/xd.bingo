<?php

use App\Enums\AiOnboardingStepKind;
use App\Models\AiOnboardingStep;
use App\Services\Ai\Onboarding\OnboardingStepRegistry;
use App\Services\Ai\Onboarding\Support\OnboardingLookingForCopy;
use Illuminate\Database\Migrations\Migration;

/**
 * Insert looking_for step immediately after startConversionAfterLocation
 * (before self_appearance). In-flight session snapshots are left alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        $sortOrder = $this->resolveSortOrder();
        $defaults = $this->defaultStepPayload($sortOrder);

        $existing = AiOnboardingStep::query()
            ->where('key', OnboardingLookingForCopy::STEP_KEY)
            ->first();

        if ($existing === null) {
            AiOnboardingStep::query()->create($defaults);
        } else {
            $update = [
                'kind' => AiOnboardingStepKind::LookingFor->value,
                'enabled' => true,
                'sort_order' => $existing->sort_order > 0 ? $existing->sort_order : $sortOrder,
                'prompts' => $existing->prompts ?: $defaults['prompts'],
            ];
            if (\Illuminate\Support\Facades\Schema::hasColumn('ai_onboarding_steps', 'single_question_only')) {
                $update['single_question_only'] = true;
            }
            $existing->update($update);
        }

        app(OnboardingStepRegistry::class)->flushCache();
    }

    public function down(): void
    {
        AiOnboardingStep::query()
            ->where('key', OnboardingLookingForCopy::STEP_KEY)
            ->where('kind', AiOnboardingStepKind::LookingFor->value)
            ->delete();

        app(OnboardingStepRegistry::class)->flushCache();
    }

    private function resolveSortOrder(): int
    {
        $bridge = AiOnboardingStep::query()
            ->where('key', 'startConversionAfterLocation')
            ->first();

        if ($bridge !== null) {
            return (int) $bridge->sort_order + 10;
        }

        $appearance = AiOnboardingStep::query()
            ->where('key', 'self_appearance')
            ->first();

        if ($appearance !== null) {
            return max(60, (int) $appearance->sort_order - 10);
        }

        $location = AiOnboardingStep::query()->where('key', 'location')->first();

        return $location !== null ? (int) $location->sort_order + 20 : 60;
    }

    /**
     * @return array<string, mixed>
     */
    private function defaultStepPayload(int $sortOrder): array
    {
        $payload = [
            'key' => OnboardingLookingForCopy::STEP_KEY,
            'kind' => AiOnboardingStepKind::LookingFor->value,
            'tag_type' => null,
            'tag_types' => [],
            'assignment_type' => null,
            'enabled' => true,
            'sort_order' => $sortOrder,
            'prompts' => [
                'ask' => OnboardingLookingForCopy::ask(),
                'error' => OnboardingLookingForCopy::invalid(),
            ],
            'ai_instructions' => null,
            'system_prompts' => null,
            'hardcoded_messages' => null,
            'extraction_config' => null,
        ];

        if (\Illuminate\Support\Facades\Schema::hasColumn('ai_onboarding_steps', 'single_question_only')) {
            $payload['single_question_only'] = true;
        }

        return $payload;
    }
};
