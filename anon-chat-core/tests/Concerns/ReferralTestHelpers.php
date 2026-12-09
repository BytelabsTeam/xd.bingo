<?php

namespace Tests\Concerns;

use App\Enums\ProductSettingKey;
use App\Enums\ReferralAwardTrigger;
use App\Enums\ReferralStatus;
use App\Enums\SubscriptionSource;
use App\Enums\SubscriptionStatus;
use App\Models\MemberSubscription;
use App\Models\ProductSetting;
use App\Models\ReferralMilestoneClaim;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

trait ReferralTestHelpers
{
    protected function setReferralAwardTrigger(ReferralAwardTrigger $trigger): void
    {
        ProductSetting::query()->updateOrCreate(
            ['key' => ProductSettingKey::ReferralAwardTrigger->value],
            ['value' => ['v' => $trigger->value], 'updated_at' => now()],
        );
        Cache::forget('product_settings:all');
    }

    protected function setReferralProgramStartedAt(\DateTimeInterface|string $at): void
    {
        ProductSetting::query()->updateOrCreate(
            ['key' => ProductSettingKey::ReferralMilestoneProgramStartedAt->value],
            ['value' => ['v' => \Illuminate\Support\Carbon::parse($at)->toIso8601String()], 'updated_at' => now()],
        );
        Cache::forget('product_settings:all');
    }

    /**
     * Create N already-Rewarded referees for a referrer (post-cutoff by default).
     *
     * @return list<User>
     */
    protected function createRewardedReferees(User $referrer, int $count, ?\DateTimeInterface $rewardedAt = null): array
    {
        $at = $rewardedAt ?? now();
        $created = [];

        for ($i = 0; $i < $count; $i++) {
            $created[] = User::factory()->create([
                'referred_by_id' => $referrer->id,
                'referral_status' => ReferralStatus::Rewarded,
                'referral_qualified_at' => $at,
                'referral_rewarded_at' => $at,
            ]);
        }

        return $created;
    }

    protected function rewardOneRefereeViaSignup(User $referrer): User
    {
        $this->setReferralAwardTrigger(ReferralAwardTrigger::Signup);
        $referee = User::factory()->create();

        \Laravel\Sanctum\Sanctum::actingAs($referee);
        $this->postJson('/api/referral/apply', [
            'referral_code' => $referrer->referral_code,
        ])->assertOk();

        return $referee->fresh();
    }

    protected function activeReferralSubscription(User $user): ?MemberSubscription
    {
        return MemberSubscription::query()
            ->where('user_id', $user->id)
            ->where('source', SubscriptionSource::Referral)
            ->where('status', SubscriptionStatus::Active)
            ->latest('id')
            ->first();
    }

    protected function scheduledReferralSubscription(User $user): ?MemberSubscription
    {
        return MemberSubscription::query()
            ->where('user_id', $user->id)
            ->where('source', SubscriptionSource::Referral)
            ->where('status', SubscriptionStatus::Scheduled)
            ->latest('id')
            ->first();
    }

    protected function milestoneClaim(User $user, string $key): ?ReferralMilestoneClaim
    {
        return ReferralMilestoneClaim::query()
            ->where('user_id', $user->id)
            ->where('milestone_key', $key)
            ->first();
    }
}
