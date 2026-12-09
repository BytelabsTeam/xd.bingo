<?php

use App\Enums\ProductSettingKey;
use App\Models\ProductSetting;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $defaults = [
            ProductSettingKey::DiscoveryExhaustedCooldownMinutes->value => 120,
            ProductSettingKey::DiscoveryImpressionWindowDays->value => 7,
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
            ProductSettingKey::DiscoveryExhaustedCooldownMinutes->value,
            ProductSettingKey::DiscoveryImpressionWindowDays->value,
        ])->delete();
    }
};
