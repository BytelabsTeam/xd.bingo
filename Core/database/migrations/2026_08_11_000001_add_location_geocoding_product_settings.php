<?php

use App\Enums\ProductSettingKey;
use App\Models\ProductSetting;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        ProductSetting::query()->updateOrCreate(
            ['key' => ProductSettingKey::LocationGeocodingEnabled->value],
            ['value' => ['v' => true], 'updated_at' => now()],
        );

        ProductSetting::query()->updateOrCreate(
            ['key' => ProductSettingKey::LocationGeocodingDebug->value],
            ['value' => ['v' => false], 'updated_at' => now()],
        );
    }

    public function down(): void
    {
        ProductSetting::query()->whereIn('key', [
            ProductSettingKey::LocationGeocodingEnabled->value,
            ProductSettingKey::LocationGeocodingDebug->value,
        ])->delete();
    }
};
