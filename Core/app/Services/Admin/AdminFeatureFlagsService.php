<?php

namespace App\Services\Admin;

use App\Enums\ProductFeature;
use App\Enums\ProductGame;
use App\Enums\ProductSettingKey;
use App\Services\Features\FeatureGateService;
use App\Services\Settings\ProductSettingsService;

class AdminFeatureFlagsService
{
    public function __construct(
        private readonly ProductSettingsService $settings,
        private readonly FeatureGateService $featureGate,
    ) {}

    /** @return array{features: array<string, bool>} */
    public function getFeatures(): array
    {
        return ['features' => $this->featureGate->featureMap()];
    }

    /** @param  array<string, bool>  $features */
    public function updateFeatures(array $features): array
    {
        $normalized = $this->normalizeFeatureInput($features);
        $this->settings->setMany([
            ProductSettingKey::FeaturesEnabled->value => $normalized,
        ]);

        return $this->getFeatures();
    }

    /** @return array{games: array<string, bool>} */
    public function getGames(): array
    {
        return ['games' => $this->featureGate->gameMap()];
    }

    /** @param  array<string, bool>  $games */
    public function updateGames(array $games): array
    {
        $normalized = $this->normalizeGameInput($games);
        $this->settings->setMany([
            ProductSettingKey::GamesEnabled->value => $normalized,
        ]);

        return $this->getGames();
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, bool>
     */
    private function normalizeFeatureInput(array $input): array
    {
        $defaults = ProductFeature::defaults();

        foreach (ProductFeature::all() as $feature) {
            if (array_key_exists($feature->value, $input)) {
                $defaults[$feature->value] = (bool) $input[$feature->value];
            }
        }

        return $defaults;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, bool>
     */
    private function normalizeGameInput(array $input): array
    {
        $defaults = ProductGame::defaults();

        foreach (ProductGame::all() as $game) {
            if (array_key_exists($game->value, $input)) {
                $defaults[$game->value] = (bool) $input[$game->value];
            }
        }

        return $defaults;
    }
}
