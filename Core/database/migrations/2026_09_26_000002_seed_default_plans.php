<?php

use Database\Seeders\DefaultPlansSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        (new DefaultPlansSeeder)->run();
    }

    public function down(): void
    {
        DB::table('plan_entitlements')->delete();
        DB::table('plan_prices')->delete();
        DB::table('plans')->delete();
    }
};
