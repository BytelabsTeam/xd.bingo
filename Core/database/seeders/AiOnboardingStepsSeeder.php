<?php

namespace Database\Seeders;

use App\Models\AiOnboardingStep;
use App\Services\Ai\Onboarding\Support\OnboardingStepDefaults;
use Illuminate\Database\Seeder;

class AiOnboardingStepsSeeder extends Seeder
{
    public function run(): void
    {
        $canonicalKeys = [];

        foreach (OnboardingStepDefaults::defaultSteps() as $step) {
            $canonicalKeys[] = $step['key'];

            AiOnboardingStep::query()->updateOrCreate(
                ['key' => $step['key']],
                [
                    'kind' => $step['kind'],
                    'title' => $step['title'] ?? OnboardingStepDefaults::defaultTitle($step['key']),
                    'tag_type' => $step['tag_type'],
                    'tag_types' => $step['tag_types'] ?? null,
                    'assignment_type' => $step['assignment_type'],
                    'enabled' => true,
                    'sort_order' => $step['sort_order'],
                    'prompts' => $step['prompts'] !== [] ? $step['prompts'] : null,
                    'hardcoded_messages' => $step['hardcoded_messages'] ?? null,
                    'extraction_config' => $step['extraction_config'],
                ],
            );
        }

        AiOnboardingStep::query()
            ->whereNotIn('key', $canonicalKeys)
            ->delete();
    }
}
