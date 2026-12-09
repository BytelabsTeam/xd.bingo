<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quiz_battle_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 64)->unique();
            $table->string('title_fa', 128);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('quiz_battle_questions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('category_id')->constrained('quiz_battle_categories')->cascadeOnDelete();
            $table->text('prompt_fa');
            $table->json('options');
            $table->string('correct_option_key', 8);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['category_id', 'is_active']);
        });

        Schema::create('quiz_battle_question_feedback', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('question_id')->constrained('quiz_battle_questions')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('game_session_id')->constrained('chat_game_sessions')->cascadeOnDelete();
            $table->string('vote', 32);
            $table->timestamps();

            $table->unique(['question_id', 'user_id', 'game_session_id'], 'qb_feedback_unique');
            $table->index(['question_id', 'vote']);
        });

        Schema::create('quiz_battle_queue_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('opponent_gender', 16);
            $table->string('status', 16);
            $table->foreignId('matched_session_id')->nullable()->constrained('chat_sessions')->nullOnDelete();
            $table->foreignId('matched_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('matched_game_session_id')->nullable()->constrained('chat_game_sessions')->nullOnDelete();
            $table->unsignedInteger('join_cost_coins')->default(0);
            $table->timestamp('joined_at');
            $table->timestamp('left_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'joined_at']);
            $table->index(['user_id', 'status']);
            $table->index(['status', 'opponent_gender', 'joined_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quiz_battle_queue_entries');
        Schema::dropIfExists('quiz_battle_question_feedback');
        Schema::dropIfExists('quiz_battle_questions');
        Schema::dropIfExists('quiz_battle_categories');
    }
};
