<?php

use App\Models\ProductSetting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;

/**
 * Clear stored conversational location prompts so the extract-only default applies.
 */
return new class extends Migration
{
    private const LOCATION_KEY = 'ai_system_prompt_location';

    public function up(): void
    {
        ProductSetting::query()->where('key', self::LOCATION_KEY)->delete();

        Cache::forget('product_settings:all');
    }

    public function down(): void
    {
        // Irreversible: custom conversational prompts are not restored.
    }
};
