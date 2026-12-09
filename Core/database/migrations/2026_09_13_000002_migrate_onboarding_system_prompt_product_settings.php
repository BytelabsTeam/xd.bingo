<?php

use App\Models\ProductSetting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;

return new class extends Migration
{
    private const OLD_CHAT_KEY = 'ai_system_prompt_chat';

    private const NEW_LOCATION_KEY = 'ai_system_prompt_location';

    /** @var list<string> */
    private const DELETE_KEYS = [
        'ai_system_prompt_chat',
        'ai_system_prompt_tag_message',
        'ai_system_prompt_behavior_synthesis',
        'ai_onboarding_min_behavior_tags',
    ];

    public function up(): void
    {
        $chatSetting = ProductSetting::query()->where('key', self::OLD_CHAT_KEY)->first();
        $locationSetting = ProductSetting::query()->where('key', self::NEW_LOCATION_KEY)->first();

        if ($chatSetting !== null && ($locationSetting === null || ($locationSetting->value['v'] ?? null) === null)) {
            ProductSetting::query()->updateOrCreate(
                ['key' => self::NEW_LOCATION_KEY],
                [
                    'value' => $chatSetting->value,
                    'updated_at' => now(),
                ],
            );
        }

        ProductSetting::query()->whereIn('key', self::DELETE_KEYS)->delete();

        Cache::forget('product_settings:all');
    }

    public function down(): void
    {
        $locationSetting = ProductSetting::query()->where('key', self::NEW_LOCATION_KEY)->first();

        if ($locationSetting !== null) {
            ProductSetting::query()->updateOrCreate(
                ['key' => self::OLD_CHAT_KEY],
                [
                    'value' => $locationSetting->value,
                    'updated_at' => now(),
                ],
            );
        }

        ProductSetting::query()->where('key', self::NEW_LOCATION_KEY)->delete();

        Cache::forget('product_settings:all');
    }
};
