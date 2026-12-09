<?php

use App\Enums\ProductSettingKey;
use App\Models\ProductSetting;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $defaults = [
            ProductSettingKey::DiscoveryBoostCoins->value => 90,
            ProductSettingKey::DiscoveryBoostDurationHours->value => 24,
            ProductSettingKey::DiscoveryBoostAppearPercent->value => 30,
            ProductSettingKey::DiscoveryBoostMaxPerPage->value => 3,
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
            ProductSettingKey::DiscoveryBoostCoins->value,
            ProductSettingKey::DiscoveryBoostDurationHours->value,
            ProductSettingKey::DiscoveryBoostAppearPercent->value,
            ProductSettingKey::DiscoveryBoostMaxPerPage->value,
        ])->delete();
    }
};
