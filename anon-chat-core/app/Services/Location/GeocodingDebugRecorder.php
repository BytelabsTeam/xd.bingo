<?php

namespace App\Services\Location;

use App\Enums\ProductSettingKey;
use App\Services\Settings\ProductSettingsService;

/**
 * Request-scoped buffer of geocoding lookups for admin-enabled debugging.
 * Controlled by product setting `location_geocoding_debug` (Admin → AI Onboarding).
 */
final class GeocodingDebugRecorder
{
    /** @var list<array<string, mixed>> */
    private array $entries = [];

    public function __construct(
        private readonly ProductSettingsService $settings,
    ) {}

    public function enabled(): bool
    {
        return $this->boolSetting(ProductSettingKey::LocationGeocodingDebug, false);
    }

    public function geocodingEnabled(): bool
    {
        return $this->boolSetting(ProductSettingKey::LocationGeocodingEnabled, true);
    }

    /** @param  array<string, mixed>  $entry */
    public function record(array $entry): void
    {
        if (! $this->enabled()) {
            return;
        }

        $this->entries[] = $entry;
    }

    /**
     * @return list<array<string, mixed>>|null
     */
    public function snapshot(): ?array
    {
        if (! $this->enabled() || $this->entries === []) {
            return null;
        }

        return $this->entries;
    }

    public function clear(): void
    {
        $this->entries = [];
    }

    private function boolSetting(ProductSettingKey $key, bool $default): bool
    {
        $value = $this->settings->get($key, $default);

        if (is_bool($value)) {
            return $value;
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }
}
