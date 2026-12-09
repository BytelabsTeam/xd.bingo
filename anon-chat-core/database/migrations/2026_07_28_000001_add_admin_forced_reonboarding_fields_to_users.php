<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('admin_forced_reonboarding_at')->nullable()->after('onboarding_tag_restart_used_at');
            $table->text('admin_forced_reonboarding_reason')->nullable()->after('admin_forced_reonboarding_at');
            $table->foreignId('admin_forced_reonboarding_by_id')
                ->nullable()
                ->after('admin_forced_reonboarding_reason')
                ->constrained('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropForeign(['admin_forced_reonboarding_by_id']);
            $table->dropColumn([
                'admin_forced_reonboarding_at',
                'admin_forced_reonboarding_reason',
                'admin_forced_reonboarding_by_id',
            ]);
        });
    }
};
