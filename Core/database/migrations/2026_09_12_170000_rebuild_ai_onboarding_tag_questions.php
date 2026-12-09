<?php

use App\Models\AiOnboardingStep;
use App\Services\Ai\Onboarding\OnboardingStepRegistry;
use App\Services\Ai\Onboarding\Support\OnboardingStepDefaults;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Rebuild the three post-appearance tag questions, sync titles/prompts from code
 * defaults, drop obsolete step keys, and remove code-owned `single_question_only`
 * from the DB (behavior stays in OnboardingStepDefaults).
 */
return new class extends Migration
{
    public function up(): void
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
                    'ai_instructions' => $step['ai_instructions'] ?? null,
                    'system_prompts' => $step['system_prompts'] ?? null,
                    'hardcoded_messages' => $step['hardcoded_messages'] ?? null,
                    'extraction_config' => $step['extraction_config'],
                ],
            );
        }

        AiOnboardingStep::query()
            ->whereNotIn('key', $canonicalKeys)
            ->delete();

        if (Schema::hasColumn('ai_onboarding_steps', 'single_question_only')) {
            Schema::table('ai_onboarding_steps', function (Blueprint $table): void {
                $table->dropColumn('single_question_only');
            });
        }

        app(OnboardingStepRegistry::class)->flushCache();
    }

    public function down(): void
    {
        if (! Schema::hasColumn('ai_onboarding_steps', 'single_question_only')) {
            Schema::table('ai_onboarding_steps', function (Blueprint $table): void {
                $table->boolean('single_question_only')->default(true)->after('enabled');
            });
        }

        $legacyKeys = [
            'desired_tags_block_1',
            'self_tags_block_3',
            'desired_tags_block_2',
            'desired_tags_block_3',
        ];

        AiOnboardingStep::query()
            ->whereIn('key', [
                'self_tags_life_values',
                'desired_tags_appearance',
                'desired_tags_preferences',
            ])
            ->delete();

        // Best-effort restore of pre-rename keys so older code can boot; copy is not restored.
        foreach ($legacyKeys as $index => $key) {
            $payload = [
                'kind' => 'tag_collection',
                'title' => null,
                'tag_type' => null,
                'tag_types' => json_encode([]),
                'assignment_type' => $key === 'self_tags_block_3' ? 'Self' : 'Desired',
                'enabled' => true,
                'sort_order' => 80 + ($index * 10),
                'prompts' => null,
                'extraction_config' => json_encode(['enabled' => true, 'min_required' => 1]),
                'updated_at' => now(),
                'created_at' => now(),
            ];
            if (Schema::hasColumn('ai_onboarding_steps', 'single_question_only')) {
                $payload['single_question_only'] = true;
            }

            DB::table('ai_onboarding_steps')->updateOrInsert(['key' => $key], $payload);
        }

        app(OnboardingStepRegistry::class)->flushCache();
    }
};
