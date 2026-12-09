<?php

use App\Enums\ProductSettingKey;
use App\Models\ProductSetting;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        ProductSetting::query()->firstOrCreate(
            ['key' => ProductSettingKey::ProfileViewUnlockCoinsByGender->value],
            [
                'value' => [
                    'v' => [
                        'Male' => 10,
                        'Female' => 7,
                        'Other' => 10,
                    ],
                ],
                'updated_at' => now(),
            ],
        );
    }

    public function down(): void
    {
        ProductSetting::query()
            ->where('key', ProductSettingKey::ProfileViewUnlockCoinsByGender->value)
            ->delete();
    }
};
