<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_message_reactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('message_id')->constrained('chat_messages')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('emoji', 32);
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['message_id', 'user_id']);
            $table->index('message_id');
        });

        Schema::table('member_chat_inbox', function (Blueprint $table): void {
            $table->foreignId('last_read_message_id')
                ->nullable()
                ->after('last_message_preview')
                ->constrained('chat_messages')
                ->nullOnDelete();
            $table->unsignedInteger('unread_count')->default(0)->after('last_read_message_id');
            $table->foreignId('partner_last_read_message_id')
                ->nullable()
                ->after('unread_count')
                ->constrained('chat_messages')
                ->nullOnDelete();
            $table->json('last_message_reactions_summary')->nullable()->after('partner_last_read_message_id');
        });
    }

    public function down(): void
    {
        Schema::table('member_chat_inbox', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('partner_last_read_message_id');
            $table->dropColumn('unread_count');
            $table->dropConstrainedForeignId('last_read_message_id');
            $table->dropColumn('last_message_reactions_summary');
        });

        Schema::dropIfExists('chat_message_reactions');
    }
};
