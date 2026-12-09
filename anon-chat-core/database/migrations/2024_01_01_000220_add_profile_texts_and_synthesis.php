<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->text('self_text')->nullable()->after('bio');
            $table->text('desired_text')->nullable()->after('self_text');
        });

        Schema::table('ai_onboarding_sessions', function (Blueprint $table): void {
            $table->json('profile_text_synthesis')->nullable()->after('behavior_synthesis');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['self_text', 'desired_text']);
        });

        Schema::table('ai_onboarding_sessions', function (Blueprint $table): void {
            $table->dropColumn('profile_text_synthesis');
        });
    }
};
