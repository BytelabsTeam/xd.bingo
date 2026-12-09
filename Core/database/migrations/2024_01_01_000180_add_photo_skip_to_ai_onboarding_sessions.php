<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_onboarding_sessions', function (Blueprint $table): void {
            $table->timestamp('photo_skipped_at')->nullable()->after('hardcoded_progress');
        });
    }

    public function down(): void
    {
        Schema::table('ai_onboarding_sessions', function (Blueprint $table): void {
            $table->dropColumn('photo_skipped_at');
        });
    }
};
