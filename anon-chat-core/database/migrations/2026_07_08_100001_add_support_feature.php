<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'is_support')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->boolean('is_support')->default(false)->after('is_beta');
            });
        }

        if (! Schema::hasIndex('users', 'users_is_support_index')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->index('is_support');
            });
        }

        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'sqlite') {
            DB::statement(
                'CREATE UNIQUE INDEX IF NOT EXISTS chat_sessions_support_member_unique ON chat_sessions (member_one_id) WHERE product_line = \'Support\''
            );
        } elseif ($driver === 'mysql') {
            if (! Schema::hasColumn('chat_sessions', 'support_member_key')) {
                // MariaDB/MySQL do not support partial indexes; use a generated column instead.
                DB::statement(<<<'SQL'
                    ALTER TABLE chat_sessions
                    ADD COLUMN support_member_key BIGINT UNSIGNED
                    GENERATED ALWAYS AS (
                        CASE WHEN product_line = 'Support' THEN member_one_id ELSE NULL END
                    ) VIRTUAL
                    SQL
                );
            }

            if (! Schema::hasIndex('chat_sessions', 'chat_sessions_support_member_unique')) {
                DB::statement(
                    'CREATE UNIQUE INDEX chat_sessions_support_member_unique ON chat_sessions (support_member_key)'
                );
            }
        }
    }

    public function down(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'sqlite') {
            DB::statement('DROP INDEX IF EXISTS chat_sessions_support_member_unique');
        } elseif ($driver === 'mysql') {
            if (Schema::hasIndex('chat_sessions', 'chat_sessions_support_member_unique')) {
                Schema::table('chat_sessions', function (Blueprint $table): void {
                    $table->dropUnique('chat_sessions_support_member_unique');
                });
            }

            if (Schema::hasColumn('chat_sessions', 'support_member_key')) {
                Schema::table('chat_sessions', function (Blueprint $table): void {
                    $table->dropColumn('support_member_key');
                });
            }
        }

        if (Schema::hasIndex('users', 'users_is_support_index')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropIndex(['is_support']);
            });
        }

        if (Schema::hasColumn('users', 'is_support')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropColumn('is_support');
            });
        }
    }
};
