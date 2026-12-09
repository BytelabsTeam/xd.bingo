<?php

namespace App\Services\Plan;

use App\Enums\ProductSettingKey;
use App\Enums\SubscriptionSource;
use App\Models\Plan;
use App\Models\User;
use App\Services\Settings\ProductSettingsService;

class SubscriptionRewardService
{
    public function __construct(
        private readonly ProductSettingsService $settings,
        private readonly PlanCatalogService $catalog,
        private readonly ActiveSubscriptionResolver $subscriptions,
        private readonly SubscriptionActivationService $activation,
    ) {}

    public function grantVerification(User $user): void
    {
        $this->grantDays($user, $this->days(ProductSettingKey::VerificationRewardPlanDays), 'verification');
    }

    public function grantSignup(User $user): void
    {
        $this->grantDays($user, $this->days(ProductSettingKey::SignupBonusPlanDays), 'signup');
    }

    public function grantQuizBattleWinner(User $user): void
    {
        $this->grantDays($user, $this->days(ProductSettingKey::QuizBattleWinnerRewardPlanDays), 'quiz_battle_winner');
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    public function grantDays(User $user, int $days, string $reason, array $meta = []): void
    {
        if ($days <= 0) {
            return;
        }

        $rewardPlan = $this->rewardPlan();
        $current = $this->subscriptions->activeSubscription($user);

        if ($current !== null && (int) $current->plan->sort_order >= (int) $rewardPlan->sort_order) {
            $already = (int) (($current->meta['days'] ?? 0));
            $this->activation->extendCurrent($user, $days, array_merge($meta, [
                'reward_reason' => $reason,
                'days' => $already + $days,
            ]));

            return;
        }

        $this->activation->grant(
            $user,
            $rewardPlan,
            now()->addDays($days),
            SubscriptionSource::Reward,
            null,
            null,
            array_merge($meta, ['reward_reason' => $reason, 'days' => $days]),
        );
    }

    private function rewardPlan(): Plan
    {
        $code = (string) $this->settings->get(ProductSettingKey::RewardPlanCode, 'pro');

        return $this->catalog->findByCode($code) ?? $this->catalog->findByCode('pro') ?? $this->catalog->freeTier();
    }

    private function days(ProductSettingKey $key): int
    {
        return max(0, $this->settings->getInt($key, 0));
    }
}
