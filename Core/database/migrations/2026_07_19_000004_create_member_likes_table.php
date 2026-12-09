<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_likes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('liker_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('liked_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('like_transaction_id')->nullable()->constrained('coin_transactions')->nullOnDelete();
            $table->timestamp('unlocked_at')->nullable();
            $table->foreignId('unlock_transaction_id')->nullable()->constrained('coin_transactions')->nullOnDelete();
            $table->timestamp('matched_at')->nullable();
            $table->foreignId('chat_session_id')->nullable()->constrained('chat_sessions')->nullOnDelete();
            $table->timestamps();

            $table->unique(['liker_id', 'liked_id']);
            $table->index(['liked_id', 'unlocked_at']);
            $table->index(['liked_id', 'created_at']);
        });

        if (Schema::getConnection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE member_likes ADD CONSTRAINT member_likes_liker_ne_liked CHECK (liker_id <> liked_id)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('member_likes');
    }
};
