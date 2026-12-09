<?php

use App\Enums\AiOnboardingStepKind;
use App\Models\AiOnboardingStep;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        AiOnboardingStep::query()
            ->where('kind', AiOnboardingStepKind::MatchPreview)
            ->each(function (AiOnboardingStep $step): void {
                $config = is_array($step->extraction_config) ? $step->extraction_config : [];
                $config['candidate_count'] = 3;
                $step->update(['extraction_config' => $config]);
            });
    }

    public function down(): void
    {
        AiOnboardingStep::query()
            ->where('kind', AiOnboardingStepKind::MatchPreview)
            ->each(function (AiOnboardingStep $step): void {
                $config = is_array($step->extraction_config) ? $step->extraction_config : [];
                $config['candidate_count'] = 2;
                $step->update(['extraction_config' => $config]);
            });
    }
};
