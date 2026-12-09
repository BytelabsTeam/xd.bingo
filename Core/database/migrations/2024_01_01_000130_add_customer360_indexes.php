<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('member_blocks', function (Blueprint $table): void {
            $table->index(['blocked_user_id', 'scope']);
        });

        Schema::table('user_reports', function (Blueprint $table): void {
            $table->index(['reporter_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('member_blocks', function (Blueprint $table): void {
            $table->dropIndex(['blocked_user_id', 'scope']);
        });

        Schema::table('user_reports', function (Blueprint $table): void {
            $table->dropIndex(['reporter_id', 'created_at']);
        });
    }
};
