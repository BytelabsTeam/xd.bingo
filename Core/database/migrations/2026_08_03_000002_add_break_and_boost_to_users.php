<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('break_enabled')->default(false)->after('profile_hidden');
            $table->timestamp('boost_expires_at')->nullable()->after('break_enabled');
            $table->index('break_enabled');
            $table->index('boost_expires_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex(['break_enabled']);
            $table->dropIndex(['boost_expires_at']);
            $table->dropColumn(['break_enabled', 'boost_expires_at']);
        });
    }
};
