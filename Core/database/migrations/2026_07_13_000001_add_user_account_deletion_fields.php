<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('deleted_at')->nullable()->after('account_status');
            $table->text('deletion_reason')->nullable()->after('deleted_at');
            $table->foreignId('deleted_by_id')->nullable()->after('deletion_reason')->constrained('users')->nullOnDelete();

            $table->index('deleted_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropForeign(['deleted_by_id']);
            $table->dropColumn(['deleted_at', 'deletion_reason', 'deleted_by_id']);
        });
    }
};
