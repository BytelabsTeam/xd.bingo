<?php

namespace Tests\Feature\Referral;

use App\Enums\ReferralAwardTrigger;
use App\Enums\ReferralStatus;
use App\Models\User;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\ReferralTestHelpers;
use Tests\TestCase;

class ReferralListApiTest extends TestCase
{
    use ReferralTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
    }

    public function test_invites_lists_referred_members_with_status(): void
    {
        $referrer = User::factory()->create();
        $invited = User::factory()->create([
            'referred_by_id' => $referrer->id,
            'referral_status' => ReferralStatus::Invited,
            'display_name' => 'Invited User',
        ]);
        $rewarded = User::factory()->create([
            'referred_by_id' => $referrer->id,
            'referral_status' => ReferralStatus::Rewarded,
            'display_name' => 'Rewarded User',
        ]);

        Sanctum::actingAs($referrer);

        $response = $this->getJson('/api/referral/invites')->assertOk();
        $payload = $response->json('data') ?? $response->json();

        $this->assertCount(2, $payload);
        $this->assertEqualsCanonicalizing(
            [$invited->id, $rewarded->id],
            array_column($payload, 'user_id'),
        );
        $this->assertContains('Invited', array_column($payload, 'status'));
        $this->assertContains('Rewarded', array_column($payload, 'status'));
    }

    public function test_rewards_summary_returns_milestone_progress(): void
    {
        $referrer = User::factory()->create();
        $this->createRewardedReferees($referrer, 3);

        Sanctum::actingAs($referrer);

        $this->getJson('/api/referral/rewards-summary')
            ->assertOk()
            ->assertJsonPath('qualified_count', 3)
            ->assertJsonPath('next_milestone.milestone_key', 'pro')
            ->assertJsonPath('next_milestone.remaining', 2)
            ->assertJsonPath('milestones.0.claimed', false)
            ->assertJsonMissingPath('total_coins_earned');
    }

    public function test_rewards_summary_updates_after_signup_trigger_reward(): void
    {
        $this->setReferralAwardTrigger(ReferralAwardTrigger::Signup);

        $referrer = User::factory()->create();
        $referee = User::factory()->create();

        Sanctum::actingAs($referee);
        $this->postJson('/api/referral/apply', [
            'referral_code' => $referrer->referral_code,
        ])->assertOk();

        Sanctum::actingAs($referrer);
        $this->getJson('/api/referral/rewards-summary')
            ->assertOk()
            ->assertJsonPath('qualified_count', 1)
            ->assertJsonPath('next_milestone.remaining', 4);
    }
}
