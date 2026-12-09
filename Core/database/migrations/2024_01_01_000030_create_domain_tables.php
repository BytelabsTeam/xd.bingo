<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_platforms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('platform', 32);
            $table->string('external_user_id');
            $table->json('platform_metadata')->nullable();
            $table->timestamp('linked_at');
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();

            $table->unique(['platform', 'external_user_id']);
            $table->index('user_id');
        });

        Schema::create('wallets', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->integer('balance')->default(0);
            $table->timestamp('updated_at')->nullable();
        });

        Schema::create('coin_rates', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('irr_per_coin');
            $table->timestamp('effective_at');
            $table->boolean('is_current')->default(false);
            $table->timestamps();

            $table->index(['is_current', 'effective_at']);
        });

        Schema::create('coin_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 32);
            $table->string('spend_reason', 64)->nullable();
            $table->integer('amount');
            $table->integer('balance_after');
            $table->string('reference_type')->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['user_id', 'created_at']);
            $table->index(['reference_type', 'reference_id']);
        });

        Schema::create('random_match_filter_types', function (Blueprint $table) {
            $table->smallIncrements('id');
            $table->string('code', 32)->unique();
            $table->string('label');
            $table->boolean('is_billable')->default(true);
            $table->timestamps();
        });

        Schema::create('random_match_filter_prices', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('filter_type_id');
            $table->foreign('filter_type_id')->references('id')->on('random_match_filter_types')->cascadeOnDelete();
            $table->unsignedInteger('coin_cost')->default(0);
            $table->timestamp('effective_from');
            $table->timestamp('effective_until')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(
                ['filter_type_id', 'is_active', 'effective_from'],
                'rmfp_type_active_from_idx',
            );
        });

        Schema::create('random_match_queue_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('status', 32);
            $table->string('match_preference', 32);
            $table->unsignedSmallInteger('age_min')->nullable();
            $table->unsignedSmallInteger('age_max')->nullable();
            $table->foreignId('filter_province_id')->nullable()->constrained('provinces')->nullOnDelete();
            $table->foreignId('filter_city_id')->nullable()->constrained('cities')->nullOnDelete();
            $table->unsignedInteger('total_filter_cost_coins')->default(0);
            $table->timestamp('joined_at');
            $table->timestamp('last_ping_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'joined_at']);
            $table->index(
                ['match_preference', 'filter_province_id', 'filter_city_id'],
                'rmqe_pref_location_idx',
            );
            $table->index('user_id');
        });

        Schema::create('random_match_queue_filters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('queue_entry_id')->constrained('random_match_queue_entries')->cascadeOnDelete();
            $table->unsignedSmallInteger('filter_type_id');
            $table->foreign('filter_type_id')->references('id')->on('random_match_filter_types')->cascadeOnDelete();
            $table->json('filter_value')->nullable();
            $table->unsignedInteger('charged_coins')->default(0);
            $table->foreignId('coin_transaction_id')->nullable()->constrained('coin_transactions')->nullOnDelete();
            $table->timestamps();

            $table->index('queue_entry_id');
        });

        Schema::create('member_match_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_a_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('user_b_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('matched_at');

            $table->index(['user_a_id', 'matched_at']);
            $table->index(['user_b_id', 'matched_at']);
        });

        Schema::create('chat_sessions', function (Blueprint $table) {
            $table->id();
            $table->string('product_line', 32);
            $table->string('status', 32);
            $table->foreignId('member_one_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('member_two_id')->constrained('users')->cascadeOnDelete();
            $table->boolean('member_one_revealed')->default(false);
            $table->boolean('member_two_revealed')->default(false);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamp('last_message_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'member_one_id']);
            $table->index(['status', 'member_two_id']);
            $table->index('last_message_at');
        });

        Schema::create('chat_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('session_id')->constrained('chat_sessions')->cascadeOnDelete();
            $table->foreignId('sender_id')->constrained('users')->cascadeOnDelete();
            $table->string('content_type', 32);
            $table->text('body')->nullable();
            $table->string('media_ref')->nullable();
            $table->string('system_event', 64)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['session_id', 'created_at']);
            $table->index(['sender_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_messages');
        Schema::dropIfExists('chat_sessions');
        Schema::dropIfExists('member_match_history');
        Schema::dropIfExists('random_match_queue_filters');
        Schema::dropIfExists('random_match_queue_entries');
        Schema::dropIfExists('random_match_filter_prices');
        Schema::dropIfExists('random_match_filter_types');
        Schema::dropIfExists('coin_transactions');
        Schema::dropIfExists('coin_rates');
        Schema::dropIfExists('wallets');
        Schema::dropIfExists('user_platforms');
    }
};
