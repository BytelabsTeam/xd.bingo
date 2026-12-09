<?php

namespace App\Services\Features;

use App\Enums\ProductFeature;
use App\Enums\ProductGame;
use App\Enums\ProductSettingKey;
use App\Exceptions\BusinessRuleException;
use App\Models\User;
use App\Services\Settings\ProductSettingsService;
use App\Support\ApiErrorCode;

class FeatureGateService
{
    public function __construct(
        private readonly ProductSettingsService $settings,
    ) {}

    public function isBeta(User $user): bool
    {
        return (bool) $user->is_beta;
    }

    public function isFeatureEnabled(ProductFeature $feature): bool
    {
        $map = $this->featureMap();

        return (bool) ($map[$feature->value] ?? true);
    }

    public function isGameEnabled(ProductGame $game): bool
    {
        $map = $this->gameMap();

        return (bool) ($map[$game->value] ?? true);
    }

    public function canUseFeature(User $user, ProductFeature $feature): bool
    {
        return $this->isBeta($user) || $this->isFeatureEnabled($feature);
    }

    public function canUseGame(User $user, ProductGame $game): bool
    {
        return $this->isBeta($user) || $this->isGameEnabled($game);
    }

    public function canFormRandomMatch(User $userA, User $userB): bool
    {
        return $this->canUseFeature($userA, ProductFeature::RandomMatch)
            || $this->canUseFeature($userB, ProductFeature::RandomMatch);
    }

    public function canFormTruthOrDareMatch(User $userA, User $userB): bool
    {
        return $this->canStartTruthOrDare($userA) || $this->canStartTruthOrDare($userB);
    }

    public function canStartTruthOrDare(User $user): bool
    {
        return ($this->canUseFeature($user, ProductFeature::Games)
            && $this->canUseGame($user, ProductGame::TruthOrDare));
    }

    public function canFormQuizBattleMatch(User $userA, User $userB): bool
    {
        return $this->canStartQuizBattle($userA) || $this->canStartQuizBattle($userB);
    }

    public function canStartQuizBattle(User $user): bool
    {
        return $this->canUseFeature($user, ProductFeature::Games)
            && $this->canUseGame($user, ProductGame::QuizBattle);
    }

    public function assertQuizBattleStart(User $user): void
    {
        $this->assertFeature($user, ProductFeature::Games);
        $this->assertGame($user, ProductGame::QuizBattle);
    }

    public function assertFeature(User $user, ProductFeature $feature): void
    {
        if ($this->canUseFeature($user, $feature)) {
            return;
        }

        $this->throwDisabled($feature->value);
    }

    public function assertGame(User $user, ProductGame $game): void
    {
        if ($this->canUseGame($user, $game)) {
            return;
        }

        $this->throwDisabled($game->value);
    }

    public function assertTruthOrDareStart(User $user): void
    {
        $this->assertFeature($user, ProductFeature::Games);
        $this->assertGame($user, ProductGame::TruthOrDare);
    }

    /** @return array<string, bool> */
    public function featureMap(): array
    {
        return $this->normalizeMap(
            $this->settings->getArray(ProductSettingKey::FeaturesEnabled, ProductFeature::defaults()),
            ProductFeature::defaults(),
        );
    }

    /** @return array<string, bool> */
    public function gameMap(): array
    {
        return $this->normalizeMap(
            $this->settings->getArray(ProductSettingKey::GamesEnabled, ProductGame::defaults()),
            ProductGame::defaults(),
        );
    }

    /**
     * @param  array<string, mixed>  $stored
     * @param  array<string, bool>  $defaults
     * @return array<string, bool>
     */
    private function normalizeMap(array $stored, array $defaults): array
    {
        $normalized = $defaults;

        foreach ($stored as $key => $value) {
            if (array_key_exists($key, $defaults)) {
                $normalized[$key] = (bool) $value;
            }
        }

        return $normalized;
    }

    private function throwDisabled(string $featureCode): void
    {
        throw new BusinessRuleException(
            'This feature is currently unavailable.',
            ApiErrorCode::FeatureDisabled,
            ['feature' => $featureCode],
        );
    }
}
