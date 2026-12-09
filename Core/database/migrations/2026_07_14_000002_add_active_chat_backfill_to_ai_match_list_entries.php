<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_match_list_entries', function (Blueprint $table): void {
            $table->boolean('active_chat_backfill')->default(false)->after('unlock_transaction_id');
        });
    }

    public function down(): void
    {
        Schema::table('ai_match_list_entries', function (Blueprint $table): void {
            $table->dropColumn('active_chat_backfill');
        });
    }
};
