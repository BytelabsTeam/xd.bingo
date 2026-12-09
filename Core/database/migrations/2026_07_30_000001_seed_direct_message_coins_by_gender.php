<?php

use App\Enums\ProductSettingKey;
use App\Models\ProductSetting;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $memberLegacy = $this->legacyScalar(ProductSettingKey::DirectMessageToMemberCoins);
        $verifiedLegacy = $this->legacyScalar(ProductSettingKey::DirectMessageToVerifiedMemberCoins);

        $defaults = [
            ProductSettingKey::DirectMessageToMemberCoinsByGender->value => [
                'Male' => $memberLegacy,
                'Female' => $memberLegacy,
                'Other' => $memberLegacy,
            ],
            ProductSettingKey::DirectMessageToVerifiedMemberCoinsByGender->value => [
                'Male' => $verifiedLegacy,
                'Female' => $verifiedLegacy,
                'Other' => $verifiedLegacy,
            ],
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
            ProductSettingKey::DirectMessageToMemberCoinsByGender->value,
            ProductSettingKey::DirectMessageToVerifiedMemberCoinsByGender->value,
        ])->delete();
    }

    private function legacyScalar(ProductSettingKey $key): int
    {
        $row = ProductSetting::query()->where('key', $key->value)->first();
        if ($row === null) {
            return 0;
        }

        $value = $row->value;
        if (is_array($value) && array_key_exists('v', $value)) {
            return max(0, (int) $value['v']);
        }

        return max(0, (int) $value);
    }
};
