<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_onboarding_steps', function (Blueprint $table): void {
            $table->boolean('single_question_only')->default(true)->after('enabled');
        });
    }

    public function down(): void
    {
        Schema::table('ai_onboarding_steps', function (Blueprint $table): void {
            $table->dropColumn('single_question_only');
        });
    }
};
