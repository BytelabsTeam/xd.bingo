<?php

namespace App\Services\Settings;

use App\Enums\ProductSettingKey;
use App\Models\ProductSetting;
use Illuminate\Support\Facades\Cache;

class ProductSettingsService
{
    private const CACHE_KEY = 'product_settings:all';

    public function get(ProductSettingKey|string $key, mixed $default = null): mixed
    {
        $keyString = $key instanceof ProductSettingKey ? $key->value : $key;
        $all = $this->all();

        if (array_key_exists($keyString, $all)) {
            return $all[$keyString];
        }

        return $this->configFallback($keyString, $default);
    }

    public function getInt(ProductSettingKey|string $key, int $default = 0): int
    {
        return (int) $this->get($key, $default);
    }

    public function getFloat(ProductSettingKey|string $key, float $default = 0.0): float
    {
        return (float) $this->get($key, $default);
    }

    /** @return array<string, mixed> */
    public function getArray(ProductSettingKey|string $key, array $default = []): array
    {
        $value = $this->get($key, $default);

        return is_array($value) ? $value : $default;
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, function (): array {
            $settings = [];

            ProductSetting::query()->get()->each(function (ProductSetting $setting) use (&$settings): void {
                $settings[$setting->key] = $setting->value['v'] ?? null;
            });

            return $settings;
        });
    }

    /** @param  array<string, mixed>  $values */
    public function setMany(array $values): void
    {
        foreach ($values as $key => $value) {
            ProductSetting::query()->updateOrCreate(
                ['key' => $key],
                ['value' => ['v' => $value], 'updated_at' => now()],
            );
        }

        Cache::forget(self::CACHE_KEY);
    }

    /** @return array<string, mixed> */
    public function grouped(): array
    {
        return [
            'onboarding' => $this->groupFor(ProductSettingKey::onboardingKeys()),
            'referral' => $this->groupFor(ProductSettingKey::referralKeys()),
            'discovery' => $this->groupFor(ProductSettingKey::discoveryKeys()),
            'matching' => $this->groupFor(ProductSettingKey::matchingKeys()),
            'economy' => $this->groupFor(ProductSettingKey::economyKeys()),
            'integration' => $this->groupFor(ProductSettingKey::integrationKeys()),
            'chat' => $this->groupFor(ProductSettingKey::chatKeys()),
            'games' => $this->groupFor(ProductSettingKey::gamesKeys()),
        ];
    }

    public function groupedWithAi(): array
    {
        $grouped = $this->grouped();
        $grouped['ai'] = array_merge(
            $this->groupFor(ProductSettingKey::aiKeys()),
            $this->groupFor(ProductSettingKey::aiChatPromptKeys()),
        );

        return $grouped;
    }

    /** @param  list<ProductSettingKey>  $keys */
    public function groupFor(array $keys): array
    {
        $group = [];

        foreach ($keys as $key) {
            $group[$key->value] = $this->get($key);
        }

        return $group;
    }

    private function configFallback(string $key, mixed $default): mixed
    {
        return match ($key) {
            ProductSettingKey::TagPairMatchFreeUses->value => $default ?? 4,
            ProductSettingKey::TagPairMatchReelSize->value => $default ?? 30,
            ProductSettingKey::AiMatchDailyReminderEnabled->value => config('nahsenas.ai_match_daily_reminder_enabled', $default ?? false),
            ProductSettingKey::AiMatchDailyReminderTime->value => config('nahsenas.ai_match_daily_reminder_time', $default ?? '09:00'),
            ProductSettingKey::AiMatchReminderIntervalDays->value => config('nahsenas.ai_match_reminder_interval_days', $default ?? 3),
            ProductSettingKey::OnboardingIncompleteReminderEnabled->value => config('nahsenas.onboarding_incomplete_reminder_enabled', $default ?? true),
            ProductSettingKey::OnboardingIncompleteReminderDelayHours->value => config('nahsenas.onboarding_incomplete_reminder_delay_hours', $default ?? 24),
            ProductSettingKey::OnboardingIncompleteReminderIntervalHours->value => config('nahsenas.onboarding_incomplete_reminder_interval_hours', $default ?? 24),
            ProductSettingKey::OnboardingIncompleteReminderMaxRepeats->value => config('nahsenas.onboarding_incomplete_reminder_max_repeats', $default ?? 3),
            ProductSettingKey::OnboardingIncompleteReminderMessage->value => config('nahsenas.onboarding_incomplete_reminder_message', $default ?? ''),
            ProductSettingKey::OnboardingIncompleteReminderButtonText->value => config('nahsenas.onboarding_incomplete_reminder_button_text', $default ?? 'باز کردن اپ'),
            ProductSettingKey::AiMatchCooldownDays->value => config('nahsenas.ai_match_cooldown_days', $default ?? 7),
            ProductSettingKey::MatchCooldownDays->value => config('nahsenas.match_cooldown_days', $default ?? 7),
            ProductSettingKey::OpenAiBaseUrl->value => config('nahsenas.openai.base_url', 'https://api.openai.com/v1'),
            ProductSettingKey::OpenAiApiToken->value => config('nahsenas.openai.api_key'),
            ProductSettingKey::OpenAiModel->value => config('nahsenas.openai.model', 'gpt-4o'),
            ProductSettingKey::OpenAiVisionModel->value => config('nahsenas.openai.vision_model', 'gpt-4o'),
            ProductSettingKey::RealtimeBridgeTokenTtlHours->value => config('nahsenas.realtime_bridge_token_ttl_hours', 24),
            ProductSettingKey::ChatMediaSignedUrlExpiryEnabled->value => config('nahsenas.chat_media.signed_url_expiry_enabled', true),
            ProductSettingKey::ChatMediaSignedUrlTtlHours->value => max(1, (int) ceil((int) config('nahsenas.chat_media.signed_url_ttl_seconds', 3600) / 3600)),
            ProductSettingKey::OwnTagsMaxPerUser->value => $default ?? 10,
            ProductSettingKey::LocationGeocodingEnabled->value => config('nahsenas.geocoding.enabled', $default ?? true),
            ProductSettingKey::LocationGeocodingDebug->value => config('nahsenas.geocoding.debug', $default ?? false),
            default => $default,
        };
    }
}
