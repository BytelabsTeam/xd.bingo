<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_onboarding_sessions', function (Blueprint $table) {
            $table->json('collectable_tag_extraction')->nullable()->after('behavior_synthesis');
        });
    }

    public function down(): void
    {
        Schema::table('ai_onboarding_sessions', function (Blueprint $table) {
            $table->dropColumn('collectable_tag_extraction');
        });
    }
};
