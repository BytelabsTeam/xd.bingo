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
        Schema::create('tag_pair_match_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('seeker_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('matched_user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedTinyInteger('score');
            $table->unsignedInteger('charged_coins')->default(0);
            $table->foreignId('charge_transaction_id')->nullable()->constrained('coin_transactions')->nullOnDelete();
            $table->timestamps();

            $table->index(['seeker_id', 'created_at']);
            $table->index(['seeker_id', 'matched_user_id']);
        });

        $defaults = [
            ProductSettingKey::TagPairMatchFreeUses->value => 4,
            ProductSettingKey::TagPairMatchRunCoins->value => 20,
            ProductSettingKey::TagPairMatchReelSize->value => 30,
        ];

        foreach ($defaults as $key => $value) {
            ProductSetting::query()->firstOrCreate(
                ['key' => $key],
                ['value' => ['v' => $value], 'updated_at' => now()],
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tag_pair_match_runs');

        ProductSetting::query()->whereIn('key', [
            ProductSettingKey::TagPairMatchFreeUses->value,
            ProductSettingKey::TagPairMatchRunCoins->value,
            ProductSettingKey::TagPairMatchReelSize->value,
        ])->delete();
    }
};
