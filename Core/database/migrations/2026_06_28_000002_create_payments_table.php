<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('coin_plan_id')->nullable()->constrained('coin_plans')->nullOnDelete();
            $table->string('gateway');
            $table->string('status')->default('Pending');
            $table->unsignedInteger('coins');
            // Pricing snapshot — frozen at initiate time so a later rate/discount
            // change never alters an in-flight or historical payment.
            $table->unsignedBigInteger('irr_per_coin')->default(0);
            $table->unsignedBigInteger('base_amount_irr')->default(0);
            $table->string('discount_type')->nullable();
            $table->unsignedBigInteger('discount_value')->default(0);
            $table->unsignedBigInteger('discount_amount_irr')->default(0);
            // Final amount actually charged (base - discount).
            $table->unsignedBigInteger('amount_irr');
            $table->string('gateway_invoice_id')->nullable();
            $table->text('gateway_payment_link')->nullable();
            $table->string('platform')->nullable();
            $table->text('return_url')->nullable();
            $table->foreignId('coin_transaction_id')->nullable()->constrained('coin_transactions')->nullOnDelete();
            $table->timestamp('paid_at')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
            $table->index(['gateway', 'gateway_invoice_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
