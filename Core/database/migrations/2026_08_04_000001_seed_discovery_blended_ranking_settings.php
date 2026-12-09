<?php

use App\Enums\ProductSettingKey;
use App\Models\ProductSetting;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $defaults = [
            ProductSettingKey::DiscoveryRankingMode->value => 'legacy',
            ProductSettingKey::DiscoveryCandidatePoolSize->value => 400,
            ProductSettingKey::DiscoveryLowInboundThreshold->value => 2,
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
        ProductSetting::query()->whereIn('key', [
            ProductSettingKey::DiscoveryRankingMode->value,
            ProductSettingKey::DiscoveryCandidatePoolSize->value,
            ProductSettingKey::DiscoveryLowInboundThreshold->value,
        ])->delete();
    }
};
