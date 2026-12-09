<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_onboarding_steps', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 64)->unique();
            $table->string('kind', 32);
            $table->string('tag_type', 32)->nullable();
            $table->string('assignment_type', 32)->nullable();
            $table->boolean('enabled')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->json('prompts')->nullable();
            $table->json('hardcoded_messages')->nullable();
            $table->json('extraction_config')->nullable();
            $table->timestamps();

            $table->index(['enabled', 'sort_order']);
        });

        Schema::table('ai_onboarding_sessions', function (Blueprint $table): void {
            $table->json('steps_snapshot')->nullable()->after('pending_location');
            $table->json('hardcoded_progress')->nullable()->after('steps_snapshot');
        });
    }

    public function down(): void
    {
        Schema::table('ai_onboarding_sessions', function (Blueprint $table): void {
            $table->dropColumn(['steps_snapshot', 'hardcoded_progress']);
        });

        Schema::dropIfExists('ai_onboarding_steps');
    }
};
