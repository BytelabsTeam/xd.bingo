<?php

use App\Enums\ProductSettingKey;
use App\Models\ProductSetting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;

return new class extends Migration
{
    public function up(): void
    {
        ProductSetting::query()->updateOrCreate(
            ['key' => ProductSettingKey::AiMatchDailyReminderEnabled->value],
            [
                'value' => ['v' => false],
                'updated_at' => now(),
            ],
        );

        Cache::forget('product_settings:all');
    }

    public function down(): void
    {
        ProductSetting::query()->updateOrCreate(
            ['key' => ProductSettingKey::AiMatchDailyReminderEnabled->value],
            [
                'value' => ['v' => true],
                'updated_at' => now(),
            ],
        );

        Cache::forget('product_settings:all');
    }
};
