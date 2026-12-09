<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tag_pair_match_runs', function (Blueprint $table): void {
            $table->text('compatibility_text')->nullable()->after('charge_transaction_id');
        });
    }

    public function down(): void
    {
        Schema::table('tag_pair_match_runs', function (Blueprint $table): void {
            $table->dropColumn('compatibility_text');
        });
    }
};
