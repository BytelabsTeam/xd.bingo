<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_match_list_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('viewer_id')->constrained('users')->cascadeOnDelete();
            $table->date('period_date');
            $table->foreignId('candidate_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedTinyInteger('rank');
            $table->unsignedTinyInteger('match_score');
            $table->boolean('photo_visible')->default(false);
            $table->timestamp('unlocked_at')->nullable();
            $table->foreignId('unlock_transaction_id')->nullable()->constrained('coin_transactions')->nullOnDelete();
            $table->timestamps();

            $table->unique(['viewer_id', 'period_date', 'candidate_id']);
            $table->index(['viewer_id', 'period_date']);
            $table->index(['candidate_id', 'period_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_match_list_entries');
    }
};
