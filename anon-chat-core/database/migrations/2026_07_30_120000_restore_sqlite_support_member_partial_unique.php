<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SQLite table rebuilds (e.g. adding soft-delete columns) recreate indexes without
 * partial WHERE clauses. Restore the Support-only unique on member_one_id.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'sqlite') {
            return;
        }

        DB::statement('DROP INDEX IF EXISTS chat_sessions_support_member_unique');
        DB::statement(
            'CREATE UNIQUE INDEX chat_sessions_support_member_unique ON chat_sessions (member_one_id) WHERE product_line = \'Support\''
        );
    }

    public function down(): void
    {
        // Keep the corrected partial index; rolling back would reintroduce the bug.
    }
};
