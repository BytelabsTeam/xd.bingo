<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_activity_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('activity_hour');
            $table->string('source', 32)->default('presence');
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['user_id', 'activity_hour']);
            $table->index(['activity_hour']);
            $table->index(['created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_activity_events');
    }
};
