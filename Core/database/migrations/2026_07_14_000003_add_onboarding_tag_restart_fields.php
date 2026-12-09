<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('onboarding_tag_restart_used_at')->nullable()->after('onboarding_completed');
        });

        Schema::table('ai_onboarding_sessions', function (Blueprint $table): void {
            $table->string('kind', 32)->default('initial')->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('ai_onboarding_sessions', function (Blueprint $table): void {
            $table->dropColumn('kind');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('onboarding_tag_restart_used_at');
        });
    }
};
