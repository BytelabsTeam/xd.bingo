<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('member_chat_inbox', function (Blueprint $table): void {
            $table->softDeletes();
            $table->unsignedBigInteger('history_cleared_before_message_id')->nullable()->after('last_message_id');
            $table->index(['user_id', 'deleted_at']);
        });

        Schema::table('chat_sessions', function (Blueprint $table): void {
            $table->timestamp('deleted_at')->nullable()->after('last_message_at');
            $table->foreignId('deleted_by')->nullable()->after('deleted_at')->constrained('users')->nullOnDelete();
            $table->index('deleted_at');
        });
    }

    public function down(): void
    {
        Schema::table('chat_sessions', function (Blueprint $table): void {
            $table->dropForeign(['deleted_by']);
            $table->dropColumn(['deleted_at', 'deleted_by']);
        });

        Schema::table('member_chat_inbox', function (Blueprint $table): void {
            $table->dropIndex(['user_id', 'deleted_at']);
            $table->dropColumn('history_cleared_before_message_id');
            $table->dropSoftDeletes();
        });
    }
};
