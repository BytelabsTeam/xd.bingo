<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_more_infos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('job', 20)->nullable();
            $table->string('education', 32)->nullable();
            $table->string('field_of_study', 20)->nullable();
            $table->string('exercise', 32)->nullable();
            $table->string('drinking', 32)->nullable();
            $table->string('smoking', 32)->nullable();
            $table->timestamps();

            $table->unique('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_more_infos');
    }
};
