<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_onboarding_steps', function (Blueprint $table): void {
            $table->dropColumn(['ai_instructions', 'system_prompts']);
        });
    }

    public function down(): void
    {
        Schema::table('ai_onboarding_steps', function (Blueprint $table): void {
            $table->json('ai_instructions')->nullable()->after('prompts');
            $table->json('system_prompts')->nullable()->after('ai_instructions');
        });
    }
};
