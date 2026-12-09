<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_geos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->unsignedInteger('accuracy_m')->nullable();
            $table->string('geohash', 12)->nullable();
            $table->timestamp('recorded_at')->nullable();
            $table->boolean('is_active')->default(false);
            $table->string('source', 32)->nullable();
            $table->timestamps();

            $table->unique('user_id');
            $table->index('geohash');
            $table->index(['is_active', 'geohash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_geos');
    }
};
