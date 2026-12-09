<?php

use App\Enums\ProductSettingKey;
use App\Models\ProductSetting;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $defaults = [
            ProductSettingKey::LikeSendCoinsByGender->value => [
                'Male' => 5,
                'Female' => 3,
                'Other' => 5,
            ],
            ProductSettingKey::LikeUnlockCoinsByGender->value => [
                'Male' => 10,
                'Female' => 7,
                'Other' => 10,
            ],
            ProductSettingKey::LikeMatchSystemMessageFa->value => 'شما در تاریخ {date} با همدیگر مچ شدید',
            ProductSettingKey::LikeMatchSystemMessageEn->value => 'You matched with each other on {date}',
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
            ProductSettingKey::LikeSendCoinsByGender->value,
            ProductSettingKey::LikeUnlockCoinsByGender->value,
            ProductSettingKey::LikeMatchSystemMessageFa->value,
            ProductSettingKey::LikeMatchSystemMessageEn->value,
        ])->delete();
    }
};
