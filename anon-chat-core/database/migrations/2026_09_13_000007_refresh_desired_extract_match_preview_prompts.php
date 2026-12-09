<?php

use App\Models\ProductSetting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;

/**
 * Re-apply Desired Appearance/Soft extract defaults that include rich match-preview evidence.
 */
return new class extends Migration
{
    private const DELETE_KEYS = [
        'ai_system_prompt_extract_desired_appearance',
        'ai_system_prompt_extract_desired_soft',
    ];

    public function up(): void
    {
        ProductSetting::query()->whereIn('key', self::DELETE_KEYS)->delete();

        Cache::forget('product_settings:all');
    }

    public function down(): void
    {
        // Irreversible: stored extract templates are not restored.
    }
};
