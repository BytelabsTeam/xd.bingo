<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('truth_or_dare_question_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name_en', 128);
            $table->string('name_fa', 128);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('truth_or_dare_questions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('category_id')->constrained('truth_or_dare_question_categories')->cascadeOnDelete();
            $table->text('content_en');
            $table->text('content_fa');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['category_id', 'is_active']);
        });

        Schema::create('chat_game_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('chat_session_id')->constrained('chat_sessions')->cascadeOnDelete();
            $table->string('game_type', 32);
            $table->string('mode', 32);
            $table->string('status', 16);
            $table->string('phase', 64);
            $table->json('state')->nullable();
            $table->foreignId('started_by_id')->constrained('users');
            $table->timestamp('started_at');
            $table->foreignId('ended_by_id')->nullable()->constrained('users');
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();

            $table->index(['chat_session_id', 'status']);
        });

        Schema::create('truth_or_dare_queue_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('mode', 32);
            $table->string('status', 16);
            $table->foreignId('matched_session_id')->nullable()->constrained('chat_sessions')->nullOnDelete();
            $table->foreignId('matched_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('join_cost_coins')->default(0);
            $table->timestamp('joined_at');
            $table->timestamp('left_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'joined_at']);
            $table->index(['user_id', 'status']);
        });

        Schema::table('chat_messages', function (Blueprint $table): void {
            $table->json('metadata')->nullable()->after('system_event');
        });
    }

    public function down(): void
    {
        Schema::table('chat_messages', function (Blueprint $table): void {
            $table->dropColumn('metadata');
        });

        Schema::dropIfExists('truth_or_dare_queue_entries');
        Schema::dropIfExists('chat_game_sessions');
        Schema::dropIfExists('truth_or_dare_questions');
        Schema::dropIfExists('truth_or_dare_question_categories');
    }
};
