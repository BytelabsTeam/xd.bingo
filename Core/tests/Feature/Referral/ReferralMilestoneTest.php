<?php

namespace Tests\Feature\Referral;

use App\Enums\MemberEventType;
use App\Enums\PlanDuration;
use App\Enums\Platform;
use App\Enums\ReferralAwardTrigger;
use App\Enums\ReferralStatus;
use App\Enums\SubscriptionSource;
use App\Enums\SubscriptionStatus;
use App\Jobs\DispatchIntegrationWebhookJob;
use App\Models\MemberSubscription;
use App\Models\User;
use App\Models\UserPlatform;
use App\Services\Referral\ReferralMilestoneService;
use App\Services\Referral\ReferralQualificationService;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\PlanTestHelpers;
use Tests\Concerns\ReferralTestHelpers;
use Tests\TestCase;

class ReferralMilestoneTest extends TestCase
{
    use PlanTestHelpers;
    use ReferralTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
        $this->setReferralAwardTrigger(ReferralAwardTrigger::Signup);
    }

    public function test_no_per_invite_plan_day_grants(): void
    {
        $referrer = User::factory()->create();
        $this->rewardOneRefereeViaSignup($referrer);

        $this->assertSame(0, $this->rewardPlanDays($referrer->fresh(), 'referral_referrer'));
        $this->assertNull($this->activeReferralSubscription($referrer->fresh()));
        $this->assertSame(1, app(ReferralMilestoneService::class)->qualifiedCount($referrer->fresh()));
    }

    public function test_fifth_rewarded_invite_grants_pro_once(): void
    {
        $referrer = User::factory()->create();
        $this->createRewardedReferees($referrer, 4);

        $this->rewardOneRefereeViaSignup($referrer);

        $sub = $this->activeReferralSubscription($referrer->fresh());
        $this->assertNotNull($sub);
        $this->assertSame('pro', $sub->plan->code);
        $this->assertSame(SubscriptionSource::Referral, $sub->source);
        $this->assertSame(PlanDuration::OneMonth, $sub->duration);
        $this->assertTrue($sub->ends_at->greaterThan(now()->addDays(29)));
        $this->assertSame('referral_milestone', $sub->meta['reward_reason'] ?? null);
        $this->assertSame('pro', $sub->meta['milestone_key'] ?? null);

        $claim = $this->milestoneClaim($referrer, 'pro');
        $this->assertNotNull($claim);
        $this->assertTrue($claim->granted);

        app(ReferralMilestoneService::class)->evaluate($referrer->fresh());
        $this->assertSame(
            1,
            MemberSubscription::query()
                ->where('user_id', $referrer->id)
                ->where('source', SubscriptionSource::Referral)
                ->count(),
        );
    }

    public function test_tenth_invite_upgrades_to_plus(): void
    {
        $referrer = User::factory()->create();
        $this->createRewardedReferees($referrer, 4);
        $this->rewardOneRefereeViaSignup($referrer);
        $this->assertSame('pro', $this->activeReferralSubscription($referrer->fresh())?->plan->code);

        $this->createRewardedReferees($referrer, 4);
        $this->rewardOneRefereeViaSignup($referrer);

        $sub = $this->activeReferralSubscription($referrer->fresh());
        $this->assertSame('plus', $sub?->plan->code);
        $this->assertTrue($this->milestoneClaim($referrer, 'plus')?->granted);
    }

    public function test_twentieth_invite_upgrades_to_ultra(): void
    {
        $referrer = User::factory()->create();
        $this->createRewardedReferees($referrer, 19);
        $this->rewardOneRefereeViaSignup($referrer);

        $sub = $this->activeReferralSubscription($referrer->fresh());
        $this->assertSame('ultra', $sub?->plan->code);
        $this->assertTrue($this->milestoneClaim($referrer, 'ultra')?->granted);
    }

    public function test_jump_to_twenty_grants_only_highest_and_claims_lower(): void
    {
        $referrer = User::factory()->create();
        $this->createRewardedReferees($referrer, 19);
        $this->rewardOneRefereeViaSignup($referrer);

        $this->assertSame('ultra', $this->activeReferralSubscription($referrer->fresh())?->plan->code);
        $this->assertFalse($this->milestoneClaim($referrer, 'pro')?->granted);
        $this->assertFalse($this->milestoneClaim($referrer, 'plus')?->granted);
        $this->assertTrue($this->milestoneClaim($referrer, 'ultra')?->granted);

        $this->assertSame(
            1,
            MemberSubscription::query()
                ->where('user_id', $referrer->id)
                ->where('source', SubscriptionSource::Referral)
                ->where('status', SubscriptionStatus::Active)
                ->count(),
        );
    }

    public function test_paid_ultra_plus_pro_milestone_schedules_downgrade(): void
    {
        $referrer = User::factory()->create();
        $this->grantPlan($referrer, 'ultra', 60);
        $ultra = MemberSubscription::query()
            ->where('user_id', $referrer->id)
            ->where('status', SubscriptionStatus::Active)
            ->firstOrFail();

        $this->createRewardedReferees($referrer, 4);
        $this->rewardOneRefereeViaSignup($referrer);

        $scheduled = $this->scheduledReferralSubscription($referrer->fresh());
        $this->assertNotNull($scheduled);
        $this->assertSame('pro', $scheduled->plan->code);
        $this->assertSame(SubscriptionStatus::Scheduled, $scheduled->status);
        $this->assertTrue($scheduled->starts_at->equalTo($ultra->ends_at));
        $this->assertSame('ultra', $ultra->fresh()->plan->code);
        $this->assertSame(SubscriptionStatus::Active, $ultra->fresh()->status);
    }

    public function test_pre_cutoff_rewarded_invites_do_not_count(): void
    {
        $started = now()->subDay();
        $this->setReferralProgramStartedAt($started);

        $referrer = User::factory()->create();
        $this->createRewardedReferees($referrer, 10, now()->subDays(3));

        $this->assertSame(0, app(ReferralMilestoneService::class)->qualifiedCount($referrer));

        $this->createRewardedReferees($referrer, 4, now());
        $this->rewardOneRefereeViaSignup($referrer);

        $this->assertSame(5, app(ReferralMilestoneService::class)->qualifiedCount($referrer->fresh()));
        $this->assertSame('pro', $this->activeReferralSubscription($referrer->fresh())?->plan->code);
    }

    public function test_rewards_summary_shape(): void
    {
        $referrer = User::factory()->create();
        $this->createRewardedReferees($referrer, 4);
        $this->rewardOneRefereeViaSignup($referrer);

        Sanctum::actingAs($referrer);
        $this->getJson('/api/referral/rewards-summary')
            ->assertOk()
            ->assertJsonPath('qualified_count', 5)
            ->assertJsonPath('milestones.0.milestone_key', 'pro')
            ->assertJsonPath('milestones.0.claimed', true)
            ->assertJsonPath('milestones.0.granted', true)
            ->assertJsonPath('milestones.1.claimed', false)
            ->assertJsonPath('next_milestone.milestone_key', 'plus')
            ->assertJsonPath('next_milestone.remaining', 5)
            ->assertJsonMissingPath('total_coins_earned');
    }

    public function test_milestone_and_qualified_webhooks(): void
    {
        Queue::fake([DispatchIntegrationWebhookJob::class]);

        $referrer = User::factory()->create(['active_platform' => Platform::Bale]);
        UserPlatform::query()->create([
            'user_id' => $referrer->id,
            'platform' => Platform::Bale,
            'external_user_id' => 'bale-milestone',
            'linked_at' => now(),
            'last_seen_at' => now(),
        ]);

        $this->createRewardedReferees($referrer, 4);
        $referee = $this->rewardOneRefereeViaSignup($referrer);

        Queue::assertPushed(DispatchIntegrationWebhookJob::class, function (DispatchIntegrationWebhookJob $job) use ($referee): bool {
            return $job->payload->eventType === MemberEventType::ReferralQualified
                && ($job->payload->data['referee_id'] ?? null) === $referee->id
                && ($job->payload->data['qualified_count'] ?? null) === 5
                && array_key_exists('next_milestone', $job->payload->data)
                && ! array_key_exists('plan_days', $job->payload->data);
        });

        Queue::assertPushed(DispatchIntegrationWebhookJob::class, function (DispatchIntegrationWebhookJob $job): bool {
            return $job->payload->eventType === MemberEventType::ReferralMilestoneReached
                && ($job->payload->data['milestone_key'] ?? null) === 'pro'
                && ($job->payload->data['plan_code'] ?? null) === 'pro'
                && ($job->payload->data['granted'] ?? null) === true
                && ($job->payload->data['cta_key'] ?? null) === 'referral.milestone.cta.next_plus'
                && ($job->payload->data['next_milestone']['milestone_key'] ?? null) === 'plus';
        });
    }

    public function test_qualification_idempotent_without_double_milestone(): void
    {
        $referrer = User::factory()->create();
        $this->createRewardedReferees($referrer, 4);
        $referee = $this->rewardOneRefereeViaSignup($referrer);

        $service = app(ReferralQualificationService::class);
        $service->evaluateForUser($referee->fresh());
        $service->evaluateForUser($referee->fresh());

        $this->assertSame(ReferralStatus::Rewarded, $referee->fresh()->referral_status);
        $this->assertSame(
            1,
            MemberSubscription::query()
                ->where('user_id', $referrer->id)
                ->where('source', SubscriptionSource::Referral)
                ->count(),
        );
    }
}
