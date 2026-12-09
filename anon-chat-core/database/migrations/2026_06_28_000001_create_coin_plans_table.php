<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coin_plans', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
            // A plan only knows how many coins it grants and an optional discount.
            // The price is computed at runtime from the current CoinRate.
            $table->unsignedInteger('coins');
            $table->string('discount_type')->default('none');
            // For percentage: 0-100. For fixed: discount amount in Rial.
            $table->unsignedBigInteger('discount_value')->default(0);
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();

            $table->index(['is_active', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('coin_plans');
    }
};
