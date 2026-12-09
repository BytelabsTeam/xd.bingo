<?php

use App\Enums\AiOnboardingStepKind;
use App\Models\AiOnboardingStep;
use App\Services\Ai\Onboarding\Support\OnboardingStepDefaults;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $defaults = OnboardingStepDefaults::defaultTagBlockAskPrompts();

        AiOnboardingStep::query()
            ->where('kind', AiOnboardingStepKind::TagCollection)
            ->each(function (AiOnboardingStep $step) use ($defaults): void {
                $key = (string) $step->key;
                $askDefaults = $defaults[$key] ?? null;
                if (! is_array($askDefaults) || $askDefaults === []) {
                    return;
                }

                $prompts = is_array($step->prompts) ? $step->prompts : [];
                $existingAsk = $prompts['ask'] ?? [];
                if (is_array($existingAsk) && ($existingAsk['fa'] ?? $existingAsk['en'] ?? '') !== '') {
                    return;
                }

                $prompts['ask'] = $askDefaults;
                $step->update(['prompts' => $prompts]);
            });
    }

    public function down(): void
    {
        // Non-destructive: leave admin/custom prompts in place.
    }
};
