<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tags', function (Blueprint $table): void {
            $table->json('translations')->nullable()->after('name_normalized');
        });

        Schema::table('ai_onboarding_sessions', function (Blueprint $table): void {
            $table->json('match_feedback')->nullable()->after('behavior_synthesis');
        });

        Schema::table('tag_user', function (Blueprint $table): void {
            // Reverse lookup: find users whose Self tags match a seeker's Desired tags.
            $table->index(['tag_id', 'assignment_type']);
        });
    }

    public function down(): void
    {
        Schema::table('tag_user', function (Blueprint $table): void {
            $table->dropIndex(['tag_id', 'assignment_type']);
        });

        Schema::table('ai_onboarding_sessions', function (Blueprint $table): void {
            $table->dropColumn('match_feedback');
        });

        Schema::table('tags', function (Blueprint $table): void {
            $table->dropColumn('translations');
        });
    }
};
