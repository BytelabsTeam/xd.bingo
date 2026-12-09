<?php

use App\Enums\ProductSettingKey;
use App\Models\ProductSetting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('referral_milestone_claims', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('milestone_key', 16);
            $table->string('plan_code', 32);
            $table->unsignedSmallInteger('threshold');
            $table->unsignedInteger('qualified_count_at_claim');
            $table->foreignId('member_subscription_id')->nullable()->constrained('member_subscriptions')->nullOnDelete();
            $table->boolean('granted')->default(false);
            $table->timestamp('claimed_at');
            $table->timestamps();

            $table->unique(['user_id', 'milestone_key'], 'referral_milestone_claims_user_milestone_uq');
            $table->index(['user_id', 'claimed_at'], 'referral_milestone_claims_user_claimed_idx');
        });

        ProductSetting::query()->firstOrCreate(
            ['key' => ProductSettingKey::ReferralMilestoneProgramStartedAt->value],
            ['value' => ['v' => now()->toIso8601String()], 'updated_at' => now()],
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('referral_milestone_claims');

        ProductSetting::query()
            ->where('key', ProductSettingKey::ReferralMilestoneProgramStartedAt->value)
            ->delete();
    }
};
