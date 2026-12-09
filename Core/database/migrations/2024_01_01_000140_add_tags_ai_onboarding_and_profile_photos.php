<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tags', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('name_normalized');
            $table->string('type', 32);
            $table->timestamps();

            $table->unique(['name_normalized', 'type']);
            $table->index('type');
        });

        Schema::create('tag_user', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tag_id')->constrained()->cascadeOnDelete();
            $table->string('assignment_type', 32);
            $table->string('source', 32)->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'tag_id', 'assignment_type']);
            $table->index(['user_id', 'assignment_type']);
        });

        Schema::create('user_profile_photos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('storage_path');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_primary')->default(false);
            $table->boolean('face_detected')->nullable();
            $table->json('ai_analysis')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'is_primary']);
        });

        Schema::create('ai_onboarding_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('status', 32);
            $table->json('messages')->nullable();
            $table->json('missing_requirements')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
        });

        Schema::table('random_match_queue_entries', function (Blueprint $table): void {
            $table->json('desired_tag_ids')->nullable()->after('filter_city_id');
        });
    }

    public function down(): void
    {
        Schema::table('random_match_queue_entries', function (Blueprint $table): void {
            $table->dropColumn('desired_tag_ids');
        });

        Schema::dropIfExists('ai_onboarding_sessions');
        Schema::dropIfExists('user_profile_photos');
        Schema::dropIfExists('tag_user');
        Schema::dropIfExists('tags');
    }
};
