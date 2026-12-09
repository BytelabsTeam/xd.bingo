<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $dropFkColumns = [
            'payments' => ['coin_transaction_id', 'coin_plan_id'],
            'member_likes' => ['like_transaction_id', 'unlock_transaction_id'],
            'member_profile_views' => ['unlock_transaction_id'],
            'ai_match_list_entries' => ['unlock_transaction_id'],
            'tag_pair_match_runs' => ['charge_transaction_id'],
            'random_match_queue_filters' => ['coin_transaction_id'],
        ];

        foreach ($dropFkColumns as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            foreach ($columns as $column) {
                if (! Schema::hasColumn($table, $column)) {
                    continue;
                }

                Schema::table($table, function (Blueprint $blueprint) use ($column): void {
                    $blueprint->dropConstrainedForeignId($column);
                });
            }
        }

        if (Schema::hasTable('payments')) {
            Schema::table('payments', function (Blueprint $table): void {
                if (Schema::hasColumn('payments', 'coins')) {
                    $table->dropColumn('coins');
                }
                if (Schema::hasColumn('payments', 'irr_per_coin')) {
                    $table->dropColumn('irr_per_coin');
                }
            });
        }

        Schema::dropIfExists('coin_plans');
        Schema::dropIfExists('coin_rates');
        Schema::dropIfExists('wallets');
        Schema::dropIfExists('coin_transactions');
        Schema::dropIfExists('member_search_filter_prices');
        Schema::dropIfExists('member_search_filter_types');
        Schema::dropIfExists('member_search_results');
    }

    public function down(): void
    {
        // Coin economy is not restored.
    }
};
