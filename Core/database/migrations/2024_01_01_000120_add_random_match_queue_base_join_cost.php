<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'sqlite') {
            if (Schema::hasColumn('random_match_queue_entries', 'base_join_cost_coins')) {
                return;
            }

            DB::statement('PRAGMA foreign_keys=off');
            DB::statement('CREATE TABLE random_match_queue_entries_new (
                id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                user_id INTEGER NOT NULL,
                status VARCHAR(32) NOT NULL,
                match_preference VARCHAR(32) NULL,
                age_min INTEGER NULL,
                age_max INTEGER NULL,
                filter_province_id INTEGER NULL,
                filter_city_id INTEGER NULL,
                total_filter_cost_coins INTEGER NOT NULL DEFAULT 0,
                base_join_cost_coins INTEGER NOT NULL DEFAULT 0,
                joined_at DATETIME NOT NULL,
                last_ping_at DATETIME NOT NULL,
                created_at DATETIME NULL,
                updated_at DATETIME NULL,
                FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,
                FOREIGN KEY(filter_province_id) REFERENCES provinces(id) ON DELETE SET NULL,
                FOREIGN KEY(filter_city_id) REFERENCES cities(id) ON DELETE SET NULL
            )');
            DB::statement('INSERT INTO random_match_queue_entries_new (
                id, user_id, status, match_preference, age_min, age_max,
                filter_province_id, filter_city_id, total_filter_cost_coins,
                base_join_cost_coins, joined_at, last_ping_at, created_at, updated_at
            ) SELECT
                id, user_id, status, match_preference, age_min, age_max,
                filter_province_id, filter_city_id, total_filter_cost_coins,
                0, joined_at, last_ping_at, created_at, updated_at
            FROM random_match_queue_entries');
            DB::statement('DROP TABLE random_match_queue_entries');
            DB::statement('ALTER TABLE random_match_queue_entries_new RENAME TO random_match_queue_entries');
            DB::statement('CREATE INDEX random_match_queue_entries_status_joined_at_index ON random_match_queue_entries (status, joined_at)');
            DB::statement('CREATE INDEX random_match_queue_entries_match_preference_filter_province_id_filter_city_id_index ON random_match_queue_entries (match_preference, filter_province_id, filter_city_id)');
            DB::statement('PRAGMA foreign_keys=on');

            return;
        }

        Schema::table('random_match_queue_entries', function (Blueprint $table): void {
            $table->unsignedInteger('base_join_cost_coins')->default(0)->after('total_filter_cost_coins');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('random_match_queue_entries', 'base_join_cost_coins')) {
            Schema::table('random_match_queue_entries', function (Blueprint $table): void {
                $table->dropColumn('base_join_cost_coins');
            });
        }
    }
};
