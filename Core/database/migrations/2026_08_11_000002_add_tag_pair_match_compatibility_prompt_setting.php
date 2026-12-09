<?php

use App\Enums\ProductSettingKey;
use App\Models\ProductSetting;
use App\Services\TagPairMatch\TagPairMatchCompatibilityService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;

return new class extends Migration
{
    public function up(): void
    {
        ProductSetting::query()->firstOrCreate(
            ['key' => ProductSettingKey::AiSystemPromptTagPairMatchCompatibility->value],
            [
                'value' => ['v' => TagPairMatchCompatibilityService::defaultPromptTemplate()],
                'updated_at' => now(),
            ],
        );

        Cache::forget('product_settings:all');
    }

    public function down(): void
    {
        ProductSetting::query()
            ->where('key', ProductSettingKey::AiSystemPromptTagPairMatchCompatibility->value)
            ->delete();

        Cache::forget('product_settings:all');
    }
};
