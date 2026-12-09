<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'sqlite') {
            DB::statement('PRAGMA foreign_keys=off');
            DB::statement('CREATE TABLE chat_sessions_new (
                id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                product_line VARCHAR(32) NOT NULL,
                status VARCHAR(32) NOT NULL,
                member_one_id INTEGER NOT NULL,
                member_two_id INTEGER NULL,
                initiator_id INTEGER NULL,
                recipient_id INTEGER NULL,
                request_status VARCHAR(32) NULL,
                request_expires_at DATETIME NULL,
                guest_sender_token VARCHAR(64) NULL,
                anonymous_alias VARCHAR(64) NULL,
                metadata TEXT NULL,
                member_one_revealed INTEGER NOT NULL DEFAULT 0,
                member_two_revealed INTEGER NOT NULL DEFAULT 0,
                started_at DATETIME NULL,
                ended_at DATETIME NULL,
                last_message_at DATETIME NULL,
                created_at DATETIME NULL,
                updated_at DATETIME NULL,
                FOREIGN KEY(member_one_id) REFERENCES users(id) ON DELETE CASCADE,
                FOREIGN KEY(member_two_id) REFERENCES users(id) ON DELETE CASCADE,
                FOREIGN KEY(initiator_id) REFERENCES users(id) ON DELETE SET NULL,
                FOREIGN KEY(recipient_id) REFERENCES users(id) ON DELETE SET NULL
            )');
            DB::statement('INSERT INTO chat_sessions_new SELECT * FROM chat_sessions');
            DB::statement('DROP TABLE chat_sessions');
            DB::statement('ALTER TABLE chat_sessions_new RENAME TO chat_sessions');
            DB::statement('PRAGMA foreign_keys=on');
        } else {
            DB::statement('ALTER TABLE chat_sessions MODIFY member_two_id BIGINT UNSIGNED NULL');
        }
    }

    public function down(): void
    {
        // irreversible without data loss if nulls exist
    }
};
