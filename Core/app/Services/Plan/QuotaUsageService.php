<?php

namespace App\Services\Plan;

use App\Enums\PlanFeatureKey;
use App\Enums\PlanQuotaPeriod;
use App\Enums\ProductSettingKey;
use App\Exceptions\PlanQuotaExceededException;
use App\Models\PlanEntitlement;
use App\Models\PlanQuotaUsage;
use App\Models\User;
use App\Services\Discovery\DiscoveryPeriod;
use App\Services\Settings\ProductSettingsService;
use Illuminate\Support\Facades\DB;

class QuotaUsageService
{
    public function __construct(
        private readonly DiscoveryPeriod $discoveryPeriod,
        private readonly ProductSettingsService $settings,
        private readonly ActiveSubscriptionResolver $subscriptions,
    ) {}

    public function periodKey(User $user, PlanEntitlement $entitlement): string
    {
        return match ($entitlement->quota_period) {
            PlanQuotaPeriod::DiscoveryPeriod => 'discovery:'.$this->discoveryPeriodKey(),
            PlanQuotaPeriod::Subscription => $this->subscriptionPeriodKey($user),
            PlanQuotaPeriod::None => 'none',
        };
    }

    public function used(User $user, PlanFeatureKey $feature, string $periodKey): int
    {
        $row = PlanQuotaUsage::query()
            ->where('user_id', $user->id)
            ->where('feature_key', $feature->value)
            ->where('period_key', $periodKey)
            ->first();

        return (int) ($row?->used ?? 0);
    }

    public function consume(
        User $user,
        PlanFeatureKey $feature,
        string $periodKey,
        int $amount,
        int $limit,
    ): int {
        if ($amount <= 0) {
            return $this->used($user, $feature, $periodKey);
        }

        return (int) DB::transaction(function () use ($user, $feature, $periodKey, $amount, $limit): int {
            $row = PlanQuotaUsage::query()
                ->where('user_id', $user->id)
                ->where('feature_key', $feature->value)
                ->where('period_key', $periodKey)
                ->lockForUpdate()
                ->first();

            $used = (int) ($row?->used ?? 0);

            if ($used + $amount > $limit) {
                throw new PlanQuotaExceededException($feature, $limit, $used);
            }

            if ($row === null) {
                $row = PlanQuotaUsage::query()->create([
                    'user_id' => $user->id,
                    'feature_key' => $feature->value,
                    'period_key' => $periodKey,
                    'used' => $used + $amount,
                ]);
            } else {
                $row->used = $used + $amount;
                $row->save();
            }

            return (int) $row->used;
        });
    }

    private function discoveryPeriodKey(): string
    {
        $minutes = max(1, $this->settings->getInt(ProductSettingKey::DiscoveryRefreshIntervalMinutes, 1440));

        return $this->discoveryPeriod->periodKey($minutes);
    }

    private function subscriptionPeriodKey(User $user): string
    {
        $subscription = $this->subscriptions->activeSubscription($user);
        if ($subscription === null) {
            return 'free:'.$user->id;
        }

        return 'sub:'.$subscription->id;
    }
}
