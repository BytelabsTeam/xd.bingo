<?php

use App\Models\ProductSetting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;

/**
 * Drop the invent-tags extract prompt; three catalog-select prompts use code defaults.
 */
return new class extends Migration
{
    private const DELETE_KEYS = [
        'ai_system_prompt_extract_tags',
        'ai_system_prompt_extract_self_soft',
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
        // Irreversible: stored extract_tags templates are not restored.
    }
};
