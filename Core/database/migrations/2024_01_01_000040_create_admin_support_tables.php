<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('is_admin')->default(false)->after('remember_token');
            $table->string('account_status', 32)->default('Active')->after('is_admin');

            $table->index('is_admin');
            $table->index('account_status');
        });

        Schema::create('product_settings', function (Blueprint $table): void {
            $table->string('key', 64)->primary();
            $table->json('value');
            $table->timestamp('updated_at')->nullable();
        });

        Schema::create('user_reports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('reporter_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('reported_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('source', 64);
            $table->text('reason')->nullable();
            $table->string('status', 32)->default('Open');
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index('reported_user_id');
        });

        Schema::create('system_broadcasts', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
            $table->text('body');
            $table->json('segment')->nullable();
            $table->string('status', 32)->default('Pending');
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('system_broadcasts');
        Schema::dropIfExists('user_reports');
        Schema::dropIfExists('product_settings');

        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex(['is_admin']);
            $table->dropIndex(['account_status']);
            $table->dropColumn(['is_admin', 'account_status']);
        });
    }
};
