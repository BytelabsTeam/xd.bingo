<?php

namespace Tests\Feature\Referral;

use App\Enums\ReferralAwardTrigger;
use App\Enums\ReferralStatus;
use App\Models\User;
use App\Services\Referral\ReferralMilestoneService;
use App\Services\Referral\ReferralQualificationService;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\PlanTestHelpers;
use Tests\Concerns\ReferralTestHelpers;
use Tests\TestCase;

class ReferralAchievementTest extends TestCase
{
    use PlanTestHelpers;
    use ReferralTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
    }

    public function test_apply_referral_code(): void
    {
        $referrer = User::factory()->create();
        $referee = User::factory()->create();

        Sanctum::actingAs($referee);

        $this->postJson('/api/referral/apply', [
            'referral_code' => $referrer->referral_code,
        ])->assertOk();

        $referee->refresh();
        $this->assertSame($referrer->id, $referee->referred_by_id);
        $this->assertSame(ReferralStatus::Invited, $referee->referral_status);
    }

    public function test_signup_trigger_marks_rewarded_without_plan_day_grant(): void
    {
        $this->setReferralAwardTrigger(ReferralAwardTrigger::Signup);

        $referrer = User::factory()->create();
        $referee = User::factory()->create();

        Sanctum::actingAs($referee);

        $this->postJson('/api/referral/apply', [
            'referral_code' => $referrer->referral_code,
        ])->assertOk();

        $referee->refresh();
        $referrer->refresh();

        $this->assertSame(ReferralStatus::Rewarded, $referee->referral_status);
        $this->assertSame(0, $this->rewardPlanDays($referrer, 'referral_referrer'));
        $this->assertSame(1, app(ReferralMilestoneService::class)->qualifiedCount($referrer));
    }

    public function test_onboarding_completed_trigger_rewards_after_complete(): void
    {
        $referrer = User::factory()->create();
        $referee = User::factory()->create(['onboarding_completed' => false]);

        Sanctum::actingAs($referee);

        $this->postJson('/api/referral/apply', [
            'referral_code' => $referrer->referral_code,
        ])->assertOk();

        $referee->refresh();
        $this->assertSame(ReferralStatus::Invited, $referee->referral_status);
        $this->assertSame(0, app(ReferralMilestoneService::class)->qualifiedCount($referrer->fresh()));

        $referee->update(['onboarding_completed' => true]);
        app(ReferralQualificationService::class)->evaluateForUser($referee->fresh());

        $this->assertSame(ReferralStatus::Rewarded, $referee->fresh()->referral_status);
        $this->assertSame(1, app(ReferralMilestoneService::class)->qualifiedCount($referrer->fresh()));
        $this->assertSame(0, $this->rewardPlanDays($referrer->fresh(), 'referral_referrer'));
    }

    public function test_onboarding_started_trigger_rewards_after_start(): void
    {
        $this->setReferralAwardTrigger(ReferralAwardTrigger::OnboardingStarted);

        $referrer = User::factory()->create();
        $referee = User::factory()->create([
            'display_name' => 'Test',
            'gender' => 'Male',
            'birth_date' => '1995-01-01',
            'onboarding_completed' => false,
        ]);

        Sanctum::actingAs($referee);

        $this->postJson('/api/referral/apply', [
            'referral_code' => $referrer->referral_code,
        ])->assertOk();

        $this->assertSame(ReferralStatus::Invited, $referee->fresh()->referral_status);

        $this->postJson('/api/ai-onboarding/start', [], ['Accept-Language' => 'fa'])
            ->assertOk();

        $this->assertSame(ReferralStatus::Rewarded, $referee->fresh()->referral_status);
        $this->assertSame(1, app(ReferralMilestoneService::class)->qualifiedCount($referrer->fresh()));
    }

    public function test_onboarding_started_trigger_does_not_reward_on_apply_alone(): void
    {
        $this->setReferralAwardTrigger(ReferralAwardTrigger::OnboardingStarted);

        $referrer = User::factory()->create();
        $referee = User::factory()->create(['onboarding_completed' => false]);

        Sanctum::actingAs($referee);

        $this->postJson('/api/referral/apply', [
            'referral_code' => $referrer->referral_code,
        ])->assertOk();

        $this->assertSame(ReferralStatus::Invited, $referee->fresh()->referral_status);
        $this->assertSame(0, app(ReferralMilestoneService::class)->qualifiedCount($referrer->fresh()));
    }

    public function test_no_referee_bonus_plan_days(): void
    {
        $this->setReferralAwardTrigger(ReferralAwardTrigger::Signup);

        $referrer = User::factory()->create();
        $referee = User::factory()->create();

        Sanctum::actingAs($referee);

        $this->postJson('/api/referral/apply', [
            'referral_code' => $referrer->referral_code,
        ])->assertOk();

        $this->assertSame(0, $this->rewardPlanDays($referrer->fresh(), 'referral_referrer'));
        $this->assertSame(0, $this->rewardPlanDays($referee->fresh(), 'referral_referee'));
    }

    public function test_evaluate_is_idempotent(): void
    {
        $this->setReferralAwardTrigger(ReferralAwardTrigger::Signup);

        $referrer = User::factory()->create();
        $referee = User::factory()->create();

        Sanctum::actingAs($referee);
        $this->postJson('/api/referral/apply', [
            'referral_code' => $referrer->referral_code,
        ])->assertOk();

        $service = app(ReferralQualificationService::class);
        $service->evaluateForUser($referee->fresh());
        $service->evaluateForUser($referee->fresh());

        $this->assertSame(1, app(ReferralMilestoneService::class)->qualifiedCount($referrer->fresh()));
    }

    public function test_onboarding_completed_trigger_does_not_reward_before_onboarding(): void
    {
        $referrer = User::factory()->create();
        $referee = User::factory()->create([
            'onboarding_completed' => false,
            'display_name' => 'Test',
            'gender' => 'Male',
            'birth_date' => '1995-01-01',
        ]);

        Sanctum::actingAs($referee);

        $this->postJson('/api/referral/apply', [
            'referral_code' => $referrer->referral_code,
        ])->assertOk();

        $this->postJson('/api/ai-onboarding/start', [], ['Accept-Language' => 'fa'])
            ->assertOk();

        $this->assertSame(ReferralStatus::Invited, $referee->fresh()->referral_status);
        $this->assertSame(0, app(ReferralMilestoneService::class)->qualifiedCount($referrer->fresh()));
    }
}
