<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_search_filter_types', function (Blueprint $table) {
            $table->smallIncrements('id');
            $table->string('code', 32)->unique();
            $table->string('label');
            $table->boolean('is_billable')->default(true);
            $table->timestamps();
        });

        Schema::create('member_search_filter_prices', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('filter_type_id');
            $table->foreign('filter_type_id')->references('id')->on('member_search_filter_types')->cascadeOnDelete();
            $table->unsignedInteger('coin_cost')->default(0);
            $table->timestamp('effective_from');
            $table->timestamp('effective_until')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(
                ['filter_type_id', 'is_active', 'effective_from'],
                'msfp_type_active_from_idx',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_search_filter_prices');
        Schema::dropIfExists('member_search_filter_types');
    }
};
