<?php

namespace Tests\Feature\Referral;

use App\Models\User;
use App\Support\ApiErrorCode;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ReferralApplyValidationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
    }

    public function test_apply_rejects_invalid_code(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/referral/apply', [
            'referral_code' => 'NOTVALID',
        ])
            ->assertUnprocessable()
            ->assertJsonPath('code', ApiErrorCode::ReferralInvalidCode->value);
    }

    public function test_apply_rejects_self_referral(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/referral/apply', [
            'referral_code' => $user->referral_code,
        ])
            ->assertUnprocessable()
            ->assertJsonPath('code', ApiErrorCode::ReferralSelfReferral->value);
    }

    public function test_apply_rejects_when_already_applied(): void
    {
        $referrer = User::factory()->create();
        $referee = User::factory()->create(['referred_by_id' => $referrer->id]);

        Sanctum::actingAs($referee);

        $this->postJson('/api/referral/apply', [
            'referral_code' => User::factory()->create()->referral_code,
        ])
            ->assertUnprocessable()
            ->assertJsonPath('code', ApiErrorCode::ReferralAlreadyApplied->value);
    }

    public function test_apply_rejects_after_grace_period(): void
    {
        $referrer = User::factory()->create();
        $referee = User::factory()->create(['created_at' => now()->subDays(8)]);

        Sanctum::actingAs($referee);

        $this->postJson('/api/referral/apply', [
            'referral_code' => $referrer->referral_code,
        ])
            ->assertUnprocessable()
            ->assertJsonPath('code', ApiErrorCode::ReferralGraceExpired->value);
    }
}
