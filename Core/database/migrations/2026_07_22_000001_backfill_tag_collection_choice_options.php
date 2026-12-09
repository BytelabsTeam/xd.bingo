<?php

use App\Enums\AiOnboardingStepKind;
use App\Models\AiOnboardingStep;
use App\Services\Ai\Onboarding\Support\OnboardingStepDefaults;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $defaults = OnboardingStepDefaults::defaultTagBlockChoiceOptions();

        AiOnboardingStep::query()
            ->where('kind', AiOnboardingStepKind::TagCollection)
            ->each(function (AiOnboardingStep $step) use ($defaults): void {
                $key = (string) $step->key;
                $optionDefaults = $defaults[$key] ?? null;
                if (! is_array($optionDefaults) || $optionDefaults === []) {
                    return;
                }

                $config = is_array($step->extraction_config) ? $step->extraction_config : [];
                $existing = $config['choice_options'] ?? null;
                if (is_array($existing) && $existing !== []) {
                    return;
                }

                $config['choice_options'] = $optionDefaults;
                if (! array_key_exists('min_required', $config)) {
                    $config['min_required'] = 1;
                }

                $step->update(['extraction_config' => $config]);
            });
    }

    public function down(): void
    {
        // Non-destructive: leave admin/custom choice_options in place.
    }
};
