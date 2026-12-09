<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_profile_views', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('viewer_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('viewed_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('unlocked_at')->nullable();
            $table->foreignId('unlock_transaction_id')->nullable()->constrained('coin_transactions')->nullOnDelete();
            $table->timestamp('last_viewed_at');
            $table->foreignId('chat_session_id')->nullable()->constrained('chat_sessions')->nullOnDelete();
            $table->timestamps();

            $table->unique(['viewer_id', 'viewed_id']);
            $table->index(['viewed_id', 'unlocked_at']);
            $table->index(['viewed_id', 'last_viewed_at']);
        });

        if (Schema::getConnection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE member_profile_views ADD CONSTRAINT member_profile_views_viewer_ne_viewed CHECK (viewer_id <> viewed_id)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('member_profile_views');
    }
};
