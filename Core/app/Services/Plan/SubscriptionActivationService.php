<?php

namespace App\Services\Plan;

use App\Enums\PlanDuration;
use App\Enums\SubscriptionSource;
use App\Enums\SubscriptionStatus;
use App\Models\MemberSubscription;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\PlanPrice;
use App\Models\User;
use App\Services\Miniapp\MiniappBootstrapCacheInvalidator;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class SubscriptionActivationService
{
    public function __construct(
        private readonly ActiveSubscriptionResolver $resolver,
        private readonly MiniappBootstrapCacheInvalidator $bootstrap,
    ) {}

    public function activateFromPayment(Payment $payment): MemberSubscription
    {
        $price = $payment->planPrice ?? PlanPrice::query()->with('plan')->findOrFail($payment->plan_price_id);

        return $this->applyPaidPlan(
            $payment->user,
            $price->plan,
            $price->duration,
            now()->addDays($price->duration->days()),
            SubscriptionSource::Purchase,
            $price,
            $payment,
            null,
        );
    }

    public function grant(
        User $user,
        Plan $plan,
        CarbonInterface $endsAt,
        SubscriptionSource $source,
        ?User $grantedBy = null,
        ?PlanDuration $duration = null,
        ?array $meta = null,
    ): MemberSubscription {
        return $this->replaceImmediately(
            $user,
            $plan,
            now(),
            $endsAt,
            $source,
            null,
            null,
            $grantedBy,
            $duration,
            $meta,
        );
    }

    public function revoke(User $user, ?string $reason = null): void
    {
        DB::transaction(function () use ($user, $reason): void {
            $rows = MemberSubscription::query()
                ->where('user_id', $user->id)
                ->whereIn('status', [SubscriptionStatus::Active->value, SubscriptionStatus::Scheduled->value])
                ->lockForUpdate()
                ->get();

            foreach ($rows as $row) {
                $meta = $row->meta ?? [];
                $meta['revoked_reason'] = $reason;
                $row->status = SubscriptionStatus::Canceled;
                $row->meta = $meta;
                $row->save();
            }
        });

        $this->bootstrap->forgetBootstrap($user);
    }

    /**
     * @param  array<string, mixed>|null  $meta
     */
    public function applyPaidPlan(
        User $user,
        Plan $plan,
        PlanDuration $duration,
        CarbonInterface $endsAt,
        SubscriptionSource $source,
        ?PlanPrice $price = null,
        ?Payment $payment = null,
        ?User $grantedBy = null,
        ?array $meta = null,
    ): MemberSubscription {
        $current = $this->resolver->activeSubscription($user);
        $incomingRank = (int) $plan->sort_order;
        $currentRank = $current !== null ? (int) $current->plan->sort_order : -1;

        if ($current !== null && $incomingRank < $currentRank && $current->ends_at !== null) {
            return $this->scheduleAfter(
                $user,
                $plan,
                $current,
                $duration,
                $source,
                $price,
                $payment,
                $grantedBy,
                $meta,
            );
        }

        return $this->replaceImmediately(
            $user,
            $plan,
            now(),
            $endsAt,
            $source,
            $price,
            $payment,
            $grantedBy,
            $duration,
            $meta,
        );
    }

    public function extendCurrent(User $user, int $days, array $meta = []): ?MemberSubscription
    {
        $current = $this->resolver->activeSubscription($user);
        if ($current === null || $days <= 0) {
            return $current;
        }

        $current->ends_at = ($current->ends_at ?? now())->copy()->addDays($days);
        $current->meta = array_merge($current->meta ?? [], $meta);
        $current->save();
        $this->bootstrap->forgetBootstrap($user);

        return $current;
    }

    /**
     * @param  array<string, mixed>|null  $meta
     */
    private function scheduleAfter(
        User $user,
        Plan $plan,
        MemberSubscription $current,
        PlanDuration $duration,
        SubscriptionSource $source,
        ?PlanPrice $price,
        ?Payment $payment,
        ?User $grantedBy,
        ?array $meta = null,
    ): MemberSubscription {
        $startsAt = $current->ends_at ?? now();

        $created = DB::transaction(function () use ($user, $plan, $current, $duration, $startsAt, $source, $price, $payment, $grantedBy, $meta): MemberSubscription {
            MemberSubscription::query()
                ->where('user_id', $user->id)
                ->where('status', SubscriptionStatus::Scheduled)
                ->update(['status' => SubscriptionStatus::Canceled->value]);

            return MemberSubscription::query()->create([
                'user_id' => $user->id,
                'plan_id' => $plan->id,
                'plan_price_id' => $price?->id,
                'status' => SubscriptionStatus::Scheduled,
                'source' => $source,
                'starts_at' => $startsAt,
                'ends_at' => $startsAt->copy()->addDays($duration->days()),
                'payment_id' => $payment?->id,
                'granted_by_id' => $grantedBy?->id,
                'duration' => $duration,
                'meta' => array_merge($meta ?? [], [
                    'downgrade_from_subscription_id' => $current->id,
                ]),
            ]);
        });

        $this->bootstrap->forgetBootstrap($user);

        return $created;
    }

    private function replaceImmediately(
        User $user,
        Plan $plan,
        CarbonInterface $startsAt,
        CarbonInterface $endsAt,
        SubscriptionSource $source,
        ?PlanPrice $price,
        ?Payment $payment,
        ?User $grantedBy,
        ?PlanDuration $duration,
        ?array $meta = null,
    ): MemberSubscription {
        $created = DB::transaction(function () use ($user, $plan, $startsAt, $endsAt, $source, $price, $payment, $grantedBy, $duration, $meta): MemberSubscription {
            $previous = MemberSubscription::query()
                ->where('user_id', $user->id)
                ->whereIn('status', [SubscriptionStatus::Active->value, SubscriptionStatus::Scheduled->value])
                ->get();

            $row = MemberSubscription::query()->create([
                'user_id' => $user->id,
                'plan_id' => $plan->id,
                'plan_price_id' => $price?->id,
                'status' => SubscriptionStatus::Active,
                'source' => $source,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'payment_id' => $payment?->id,
                'granted_by_id' => $grantedBy?->id,
                'duration' => $duration,
                'meta' => $meta,
            ]);

            foreach ($previous as $old) {
                $old->status = $old->status === SubscriptionStatus::Scheduled
                    ? SubscriptionStatus::Canceled
                    : SubscriptionStatus::Canceled;
                $old->replaced_by_id = $row->id;
                $old->save();
            }

            return $row;
        });

        $this->bootstrap->forgetBootstrap($user);

        return $created;
    }
}
