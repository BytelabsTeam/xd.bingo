<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $seeders = [
            IranLocationsSeeder::class,
            RandomMatchPricingSeeder::class,
            ProductSettingsSeeder::class,
            DefaultPlansSeeder::class,
            AiOnboardingStepsSeeder::class,
            OwnTagsSeeder::class,
            AdminUserSeeder::class,
            TruthOrDareCategoriesSeeder::class,
            QuizBattleCategoriesSeeder::class,
        ];

        if (config('app.env') === 'local') {
            // Launch-ready: gives the onboarding match-preview real candidates to score.
            $seeders[] = DemoMatchUsersSeeder::class;
            // Diverse local members for admin lists / analytics (no chat or coin txs).
            $seeders[] = DemoMembersSeeder::class;
            $seeders[] = TruthOrDareQuestionsSeeder::class;
            $seeders[] = QuizBattleQuestionsSeeder::class;
        }

        $this->call($seeders);
    }
}
