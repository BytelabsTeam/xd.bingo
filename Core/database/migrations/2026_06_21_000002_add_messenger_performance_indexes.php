<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chat_sessions', function (Blueprint $table): void {
            $table->string('direct_chat_pair_key', 64)->nullable()->after('member_two_id');
            $table->index(
                ['product_line', 'member_one_id', 'member_two_id'],
                'chat_sessions_pair_product_idx',
            );
        });

        DB::table('chat_sessions')
            ->where('product_line', 'DirectChat')
            ->orderBy('id')
            ->chunkById(200, function ($sessions): void {
                foreach ($sessions as $session) {
                    if (! $session->member_two_id) {
                        continue;
                    }

                    DB::table('chat_sessions')
                        ->where('id', $session->id)
                        ->update([
                            'direct_chat_pair_key' => min($session->member_one_id, $session->member_two_id)
                                .':'.max($session->member_one_id, $session->member_two_id),
                        ]);
                }
            });

        Schema::table('chat_sessions', function (Blueprint $table): void {
            $table->unique('direct_chat_pair_key', 'chat_sessions_direct_chat_pair_unique');
        });

        Schema::table('member_chat_inbox', function (Blueprint $table): void {
            $table->index(['user_id', 'last_message_at'], 'member_chat_inbox_user_recent_idx');
        });

        Schema::table('chat_messages', function (Blueprint $table): void {
            $table->index(['session_id', 'id'], 'chat_messages_session_id_idx');
        });
    }

    public function down(): void
    {
        Schema::table('chat_messages', function (Blueprint $table): void {
            $table->dropIndex('chat_messages_session_id_idx');
        });

        Schema::table('member_chat_inbox', function (Blueprint $table): void {
            $table->dropIndex('member_chat_inbox_user_recent_idx');
        });

        Schema::table('chat_sessions', function (Blueprint $table): void {
            $table->dropUnique('chat_sessions_direct_chat_pair_unique');
            $table->dropIndex('chat_sessions_pair_product_idx');
            $table->dropColumn('direct_chat_pair_key');
        });
    }
};
