<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('account_deletion_questions', function (Blueprint $table): void {
            $table->id();
            $table->string('prompt_fa');
            $table->string('type'); // SingleChoice | MultiChoice | FreeText | Scale
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->unsignedTinyInteger('scale_min')->nullable();
            $table->unsignedTinyInteger('scale_max')->nullable();
            $table->timestamps();

            $table->index(['is_active', 'sort_order'], 'ad_questions_active_sort_idx');
        });

        Schema::create('account_deletion_question_options', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('question_id')->constrained('account_deletion_questions')->cascadeOnDelete();
            $table->string('label_fa');
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['question_id', 'is_active', 'sort_order'], 'ad_q_opts_q_active_sort_idx');
        });

        Schema::create('account_deletion_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('platform')->nullable();
            $table->timestamps();

            $table->index(['created_at'], 'ad_events_created_idx');
            $table->index(['user_id', 'created_at'], 'ad_events_user_created_idx');
        });

        Schema::create('account_deletion_answers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('event_id')->constrained('account_deletion_events')->cascadeOnDelete();
            $table->foreignId('question_id')->nullable()->constrained('account_deletion_questions')->nullOnDelete();
            $table->string('question_type');
            $table->string('prompt_fa_snapshot');
            $table->json('selected_option_ids')->nullable();
            $table->json('selected_option_labels_snapshot')->nullable();
            $table->text('free_text')->nullable();
            $table->unsignedTinyInteger('scale_value')->nullable();
            $table->timestamps();

            $table->index(['event_id'], 'ad_answers_event_idx');
            $table->index(['question_id'], 'ad_answers_question_idx');
            $table->index(['question_type'], 'ad_answers_type_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_deletion_answers');
        Schema::dropIfExists('account_deletion_events');
        Schema::dropIfExists('account_deletion_question_options');
        Schema::dropIfExists('account_deletion_questions');
    }
};
