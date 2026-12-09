<?php

namespace App\Services\Referral;

use App\Enums\MemberEventType;
use App\Enums\PlanDuration;
use App\Enums\ProductSettingKey;
use App\Enums\ReferralMilestone;
use App\Enums\ReferralStatus;
use App\Enums\SubscriptionSource;
use App\Models\Plan;
use App\Models\ReferralMilestoneClaim;
use App\Models\User;
use App\Services\Integration\IntegrationEventDispatcher;
use App\Services\Plan\PlanCatalogService;
use App\Services\Plan\SubscriptionActivationService;
use App\Services\Settings\ProductSettingsService;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class ReferralMilestoneService
{
    public function __construct(
        private readonly ProductSettingsService $settings,
        private readonly PlanCatalogService $catalog,
        private readonly SubscriptionActivationService $activation,
        private readonly IntegrationEventDispatcher $events,
    ) {}

    public function evaluate(User $referrer): void
    {
        DB::transaction(function () use ($referrer): void {
            $locked = User::query()->lockForUpdate()->find($referrer->id);
            if (! $locked) {
                return;
            }

            $count = $this->qualifiedCount($locked);
            if ($count <= 0) {
                return;
            }

            $claimedKeys = ReferralMilestoneClaim::query()
                ->where('user_id', $locked->id)
                ->pluck('milestone_key')
                ->all();

            /** @var list<ReferralMilestone> $newlyCrossed */
            $newlyCrossed = [];
            foreach (ReferralMilestone::ladder() as $milestone) {
                if ($count < $milestone->threshold()) {
                    continue;
                }
                if (in_array($milestone->value, $claimedKeys, true)) {
                    continue;
                }
                $newlyCrossed[] = $milestone;
            }

            if ($newlyCrossed === []) {
                return;
            }

            $highest = $newlyCrossed[array_key_last($newlyCrossed)];
            $subscription = $this->grantMilestonePlan($locked, $highest, $count);

            foreach ($newlyCrossed as $milestone) {
                $isGranted = $milestone === $highest;
                ReferralMilestoneClaim::query()->create([
                    'user_id' => $locked->id,
                    'milestone_key' => $milestone->value,
                    'plan_code' => $milestone->planCode(),
                    'threshold' => $milestone->threshold(),
                    'qualified_count_at_claim' => $count,
                    'member_subscription_id' => $isGranted ? $subscription->id : null,
                    'granted' => $isGranted,
                    'claimed_at' => now(),
                ]);
            }

            $this->events->dispatchToAllLinkedPlatforms(
                MemberEventType::ReferralMilestoneReached,
                $locked,
                $this->milestoneEventPayload($highest, $count, $subscription->id, true),
            );
        });
    }

    public function qualifiedCount(User $referrer): int
    {
        $startedAt = $this->programStartedAt();

        $query = User::query()
            ->where('referred_by_id', $referrer->id)
            ->where('referral_status', ReferralStatus::Rewarded);

        if ($startedAt !== null) {
            $query->where('referral_rewarded_at', '>=', $startedAt);
        }

        return $query->count();
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(User $referrer): array
    {
        $count = $this->qualifiedCount($referrer);
        $claims = ReferralMilestoneClaim::query()
            ->where('user_id', $referrer->id)
            ->get()
            ->keyBy('milestone_key');

        $milestones = [];
        foreach (ReferralMilestone::ladder() as $milestone) {
            $claim = $claims->get($milestone->value);
            $milestones[] = [
                'milestone_key' => $milestone->value,
                'threshold' => $milestone->threshold(),
                'plan_code' => $milestone->planCode(),
                'duration' => $milestone->duration()->value,
                'claimed' => $claim !== null,
                'granted' => (bool) ($claim?->granted ?? false),
                'claimed_at' => $claim?->claimed_at?->toIso8601String(),
            ];
        }

        return [
            'qualified_count' => $count,
            'program_started_at' => $this->programStartedAt()?->toIso8601String(),
            'milestones' => $milestones,
            'next_milestone' => $this->nextMilestonePayload($count, $claims->keys()->all()),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function nextMilestonePayload(int $qualifiedCount, ?array $claimedKeys = null): ?array
    {
        $claimedKeys ??= [];

        foreach (ReferralMilestone::ladder() as $milestone) {
            if (in_array($milestone->value, $claimedKeys, true)) {
                continue;
            }

            return [
                'milestone_key' => $milestone->value,
                'plan_code' => $milestone->planCode(),
                'threshold' => $milestone->threshold(),
                'remaining' => max(0, $milestone->threshold() - $qualifiedCount),
            ];
        }

        return null;
    }

    public function programStartedAt(): ?CarbonInterface
    {
        $raw = $this->settings->get(ProductSettingKey::ReferralMilestoneProgramStartedAt, null);
        if (! is_string($raw) || $raw === '') {
            return null;
        }

        return \Illuminate\Support\Carbon::parse($raw);
    }

    /**
     * @return array<string, mixed>
     */
    public function progressPayload(int $refereeId, User $referrer): array
    {
        $count = $this->qualifiedCount($referrer);
        $claimedKeys = ReferralMilestoneClaim::query()
            ->where('user_id', $referrer->id)
            ->pluck('milestone_key')
            ->all();

        return [
            'referee_id' => $refereeId,
            'qualified_count' => $count,
            'next_milestone' => $this->nextMilestonePayload($count, $claimedKeys),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function milestoneEventPayload(
        ReferralMilestone $milestone,
        int $qualifiedCount,
        int $subscriptionId,
        bool $granted,
    ): array {
        $next = $milestone->next();

        return [
            'milestone_key' => $milestone->value,
            'plan_code' => $milestone->planCode(),
            'threshold' => $milestone->threshold(),
            'qualified_count' => $qualifiedCount,
            'duration' => PlanDuration::OneMonth->value,
            'subscription_id' => $subscriptionId,
            'granted' => $granted,
            'next_milestone' => $next === null ? null : [
                'milestone_key' => $next->value,
                'plan_code' => $next->planCode(),
                'threshold' => $next->threshold(),
                'remaining' => max(0, $next->threshold() - $qualifiedCount),
            ],
            'cta_key' => $milestone->ctaKey(),
        ];
    }

    private function grantMilestonePlan(User $referrer, ReferralMilestone $milestone, int $qualifiedCount): \App\Models\MemberSubscription
    {
        $plan = $this->resolvePlan($milestone->planCode());
        $duration = $milestone->duration();

        return $this->activation->applyPaidPlan(
            $referrer,
            $plan,
            $duration,
            now()->addDays($duration->days()),
            SubscriptionSource::Referral,
            null,
            null,
            null,
            [
                'reward_reason' => 'referral_milestone',
                'milestone_key' => $milestone->value,
                'threshold' => $milestone->threshold(),
                'qualified_count' => $qualifiedCount,
            ],
        );
    }

    private function resolvePlan(string $code): Plan
    {
        return $this->catalog->findByCode($code)
            ?? throw new \RuntimeException("Referral milestone plan [{$code}] is missing.");
    }
}
