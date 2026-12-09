<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('onboarding_match_preview_impressions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('candidate_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('viewer_user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['candidate_user_id', 'created_at'], 'omp_impressions_candidate_created_idx');
            $table->index(['viewer_user_id', 'created_at'], 'omp_impressions_viewer_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('onboarding_match_preview_impressions');
    }
};
