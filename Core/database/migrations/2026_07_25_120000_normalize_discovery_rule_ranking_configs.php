<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        // Historical JSON normalize. The discovery_rules table is dropped in 5.26.0.
    }

    public function down(): void
    {
        //
    }
};
