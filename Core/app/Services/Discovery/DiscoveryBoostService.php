<?php

namespace App\Services\Discovery;

use App\Enums\PlanFeatureKey;
use App\Enums\ProductFeature;
use App\Enums\ProductSettingKey;
use App\Http\Resources\DiscoveryBoostResultResource;
use App\Models\User;
use App\Services\Features\FeatureGateService;
use App\Services\Miniapp\MiniappBootstrapCacheInvalidator;
use App\Services\Plan\PlanGateService;
use App\Services\Settings\ProductSettingsService;

class DiscoveryBoostService
{
    public function __construct(
        private readonly ProductSettingsService $settings,
        private readonly FeatureGateService $featureGate,
        private readonly PlanGateService $planGate,
        private readonly MiniappBootstrapCacheInvalidator $bootstrapInvalidator,
    ) {}

    public function activate(User $user): DiscoveryBoostResultResource
    {
        $this->featureGate->assertFeature($user, ProductFeature::Discovery);

        $durationHours = max(1, $this->settings->getInt(ProductSettingKey::DiscoveryBoostDurationHours, 24));
        // Contract 9.0.0: each activation consumes 1 unit of discovery_boost_days (activation quota).
        $this->planGate->assertAndConsume($user, PlanFeatureKey::DiscoveryBoostDays, 1);

        $user->refresh();

        $base = $user->boost_expires_at !== null && $user->boost_expires_at->isFuture()
            ? $user->boost_expires_at->copy()
            : now();
        $expiresAt = $base->addHours($durationHours);

        $user->boost_expires_at = $expiresAt;
        $user->save();

        $fresh = $user->fresh() ?? $user;
        $this->bootstrapInvalidator->refreshProfileAndBootstrap($fresh);

        return new DiscoveryBoostResultResource([
            'boost_expires_at' => $expiresAt->toIso8601String(),
            'duration_hours' => $durationHours,
            'boost_days_spent' => 1,
            'boost_days_remaining' => $this->planGate->remaining($fresh, PlanFeatureKey::DiscoveryBoostDays),
        ]);
    }
}
