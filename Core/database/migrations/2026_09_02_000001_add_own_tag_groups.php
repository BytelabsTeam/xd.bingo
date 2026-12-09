<?php

use App\Services\OwnTags\OwnTagAppearanceMigrator;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('own_tag_groups', function (Blueprint $table): void {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->string('category', 32);
            $table->string('selection_mode', 16);
            $table->unsignedTinyInteger('min_selections')->default(1);
            $table->unsignedTinyInteger('max_selections')->default(1);
            $table->boolean('is_required')->default(true);
            $table->string('visible_to_gender', 16)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['category', 'sort_order']);
        });

        Schema::table('own_tags', function (Blueprint $table): void {
            $table->foreignId('group_id')
                ->nullable()
                ->after('category')
                ->constrained('own_tag_groups')
                ->nullOnDelete();
            $table->index(['group_id', 'is_active', 'sort_order']);
        });

        app(OwnTagAppearanceMigrator::class)->migrateCatalog();
    }

    public function down(): void
    {
        Schema::table('own_tags', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('group_id');
        });

        Schema::dropIfExists('own_tag_groups');
    }
};
