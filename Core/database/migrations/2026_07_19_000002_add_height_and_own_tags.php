<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->unsignedSmallInteger('height')->nullable()->after('birth_date');
        });

        Schema::create('own_tags', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('name_normalized');
            $table->string('category', 32);
            $table->foreignId('tag_id')->constrained('tags')->cascadeOnDelete();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['category', 'name_normalized']);
            $table->index(['is_active', 'category', 'sort_order']);
        });

        Schema::create('own_tag_user', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('own_tag_id')->constrained('own_tags')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'own_tag_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('own_tag_user');
        Schema::dropIfExists('own_tags');

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('height');
        });
    }
};
