<?php

use App\Services\Ai\Onboarding\Support\OnboardingStepDefaults;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_onboarding_steps', function (Blueprint $table): void {
            $table->json('title')->nullable()->after('key');
        });

        foreach (OnboardingStepDefaults::defaultTitles() as $key => $title) {
            DB::table('ai_onboarding_steps')
                ->where('key', $key)
                ->whereNull('title')
                ->update(['title' => json_encode($title, JSON_UNESCAPED_UNICODE)]);
        }
    }

    public function down(): void
    {
        Schema::table('ai_onboarding_steps', function (Blueprint $table): void {
            $table->dropColumn('title');
        });
    }
};
