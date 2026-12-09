<?php

use App\Enums\AiOnboardingStepKind;
use App\Models\AiOnboardingStep;
use Illuminate\Database\Migrations\Migration;

/**
 * Remove preset answer chips from self/desired tag_collection steps.
 * Free-text answers avoid near-identical tags across members.
 * Hardcoded quick_replies (e.g. باشه / ok) are untouched.
 */
return new class extends Migration
{
    public function up(): void
    {
        AiOnboardingStep::query()
            ->where('kind', AiOnboardingStepKind::TagCollection)
            ->where(function ($query): void {
                $query->where('key', 'like', 'self_tags_%')
                    ->orWhere('key', 'like', 'desired_tags_%');
            })
            ->each(function (AiOnboardingStep $step): void {
                $config = is_array($step->extraction_config) ? $step->extraction_config : [];
                if (! array_key_exists('choice_options', $config)) {
                    return;
                }

                $config['choice_options'] = [];
                $step->update(['extraction_config' => $config]);
            });
    }

    public function down(): void
    {
        // Non-destructive: do not re-seed chips (would reintroduce tag homogenization).
    }
};
