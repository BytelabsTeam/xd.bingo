<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('processed_webhook_events', function (Blueprint $table): void {
            $table->uuid('event_id')->primary();
            $table->string('event_type', 64);
            $table->string('external_user_id', 64)->nullable();
            $table->timestamp('processed_at');
        });

        Schema::create('telegram_conversations', function (Blueprint $table): void {
            $table->id();
            $table->string('external_user_id', 64)->unique();
            $table->unsignedBigInteger('core_user_id')->nullable();
            $table->string('state', 64);
            $table->json('context')->nullable();
            $table->unsignedBigInteger('last_update_id')->nullable();
            $table->timestamps();
        });

        Schema::create('telegram_callback_tokens', function (Blueprint $table): void {
            $table->string('token', 64)->primary();
            $table->string('external_user_id', 64);
            $table->string('action', 64);
            $table->json('payload')->nullable();
            $table->timestamp('expires_at');
            $table->index(['external_user_id', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_callback_tokens');
        Schema::dropIfExists('telegram_conversations');
        Schema::dropIfExists('processed_webhook_events');
    }
};
