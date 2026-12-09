<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('discovery_rules');

        Schema::table('users', function (Blueprint $table): void {
            $table->index(
                [
                    'gender',
                    'account_status',
                    'onboarding_completed',
                    'profile_hidden',
                    'break_enabled',
                    'last_active_at',
                    'city_id',
                ],
                'users_discovery_feed_idx',
            );
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex('users_discovery_feed_idx');
        });

        Schema::create('discovery_rules', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->string('viewer_gender', 16);
            $table->boolean('is_active')->default(false);
            $table->unsignedInteger('selection_weight')->default(100);
            $table->boolean('is_system_template')->default(false);
            $table->json('conditions')->nullable();
            $table->json('ranking_config');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->index(['viewer_gender', 'is_active']);
        });
    }
};
