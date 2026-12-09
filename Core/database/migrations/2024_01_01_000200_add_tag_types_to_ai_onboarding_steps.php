<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_onboarding_steps', function (Blueprint $table): void {
            $table->json('tag_types')->nullable()->after('tag_type');
        });
    }

    public function down(): void
    {
        Schema::table('ai_onboarding_steps', function (Blueprint $table): void {
            $table->dropColumn('tag_types');
        });
    }
};
