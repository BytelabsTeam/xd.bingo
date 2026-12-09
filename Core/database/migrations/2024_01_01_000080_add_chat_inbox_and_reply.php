<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chat_messages', function (Blueprint $table): void {
            $table->foreignId('reply_to_message_id')
                ->nullable()
                ->after('sender_id')
                ->constrained('chat_messages')
                ->nullOnDelete();
        });

        Schema::create('member_chat_inbox', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('session_id')->constrained('chat_sessions')->cascadeOnDelete();
            $table->string('product_line', 32);
            $table->timestamp('last_message_at')->nullable();
            $table->foreignId('last_message_id')->nullable()->constrained('chat_messages')->nullOnDelete();
            $table->string('last_message_preview', 200)->nullable();
            $table->foreignId('partner_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('partner_display_name', 255)->nullable();
            $table->string('partner_visibility', 32);
            $table->boolean('is_active')->default(false);
            $table->timestamp('pinned_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'session_id']);
            $table->index(['user_id', 'pinned_at', 'last_message_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_chat_inbox');

        Schema::table('chat_messages', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('reply_to_message_id');
        });
    }
};
