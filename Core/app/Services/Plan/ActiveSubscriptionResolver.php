<?php

namespace App\Services\Plan;

use App\Enums\PlanFeatureKey;
use App\Enums\SubscriptionStatus;
use App\Models\MemberSubscription;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ActiveSubscriptionResolver
{
    public function __construct(
        private readonly PlanCatalogService $catalog,
    ) {}

    public function currentPlan(User $user): Plan
    {
        $subscription = $this->activeSubscription($user);
        if ($subscription !== null) {
            $subscription->loadMissing('plan.entitlements');

            return $subscription->plan;
        }

        return $this->catalog->freeTier()->loadMissing('entitlements');
    }

    public function activeSubscription(User $user): ?MemberSubscription
    {
        $this->reconcile($user);

        return MemberSubscription::query()
            ->with('plan.entitlements')
            ->where('user_id', $user->id)
            ->where('status', SubscriptionStatus::Active)
            ->where('starts_at', '<=', now())
            ->where(function ($query): void {
                $query->whereNull('ends_at')->orWhere('ends_at', '>', now());
            })
            ->orderByDesc('starts_at')
            ->orderByDesc('id')
            ->first();
    }

    public function scheduledSubscription(User $user): ?MemberSubscription
    {
        $this->reconcile($user);

        return MemberSubscription::query()
            ->with('plan')
            ->where('user_id', $user->id)
            ->where('status', SubscriptionStatus::Scheduled)
            ->orderBy('starts_at')
            ->orderBy('id')
            ->first();
    }

    public function reconcile(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $now = now();

            MemberSubscription::query()
                ->where('user_id', $user->id)
                ->where('status', SubscriptionStatus::Active)
                ->whereNotNull('ends_at')
                ->where('ends_at', '<=', $now)
                ->update(['status' => SubscriptionStatus::Expired->value]);

            $hasActive = MemberSubscription::query()
                ->where('user_id', $user->id)
                ->where('status', SubscriptionStatus::Active)
                ->where('starts_at', '<=', $now)
                ->where(function ($query) use ($now): void {
                    $query->whereNull('ends_at')->orWhere('ends_at', '>', $now);
                })
                ->exists();

            if ($hasActive) {
                return;
            }

            $due = MemberSubscription::query()
                ->where('user_id', $user->id)
                ->where('status', SubscriptionStatus::Scheduled)
                ->where('starts_at', '<=', $now)
                ->orderBy('starts_at')
                ->orderBy('id')
                ->first();

            if ($due === null) {
                return;
            }

            $due->update(['status' => SubscriptionStatus::Active]);

            MemberSubscription::query()
                ->where('user_id', $user->id)
                ->where('status', SubscriptionStatus::Scheduled)
                ->where('id', '!=', $due->id)
                ->update(['status' => SubscriptionStatus::Canceled->value]);
        });
    }
}
