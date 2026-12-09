<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Appended rather than placed after `sender_id` on purpose: MariaDB can only do an
        // instant ADD COLUMN at the end of the row, and this table is too hot to rebuild.
        Schema::table('chat_messages', function (Blueprint $table): void {
            $table->string('client_message_id', 64)->nullable();
        });

        // The sender-supplied idempotency key was only ever tracked in Redis, where a
        // key still reading `pending` is invisible to ChatOutboundPersistService, so two
        // overlapping persists for one client id could both insert. This index is the
        // only cross-process guard. Rows without a client id (system messages, inbound
        // integration traffic, pre-migration history) stay exempt: MySQL treats NULLs as
        // distinct in a unique index, so any number of them may coexist.
        Schema::table('chat_messages', function (Blueprint $table): void {
            $table->unique(['session_id', 'client_message_id'], 'chat_messages_session_client_msg_unique');
        });
    }

    public function down(): void
    {
        Schema::table('chat_messages', function (Blueprint $table): void {
            $table->dropUnique('chat_messages_session_client_msg_unique');
            $table->dropColumn('client_message_id');
        });
    }
};
