<?php

namespace Tests\Feature\Referral;

use App\Enums\ReferralAwardTrigger;
use App\Enums\ReferralStatus;
use App\Models\User;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Concerns\PlanTestHelpers;
use Tests\Concerns\ReferralTestHelpers;
use Tests\TestCase;

class PhoneRegisterReferralTest extends TestCase
{
    use PlanTestHelpers;
    use ReferralTestHelpers;
    use RefreshDatabase;

    private const PHONE = '09129876543';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
    }

    public function test_phone_register_attaches_referral_code(): void
    {
        $referrer = User::factory()->create();

        $this->postJson('/api/auth/phone/send-code', ['phone' => self::PHONE])->assertOk();
        $code = Cache::get('phone_otp_plain:+989129876543');

        $verify = $this->postJson('/api/auth/phone/verify-code', [
            'phone' => self::PHONE,
            'code' => $code,
        ])->assertOk();

        $this->postJson('/api/auth/phone/register', [
            'registration_token' => $verify->json('registration_token'),
            'display_name' => 'ReferredUser',
            'gender' => 'Female',
            'birth_date' => '1998-03-20',
            'referral_code' => $referrer->referral_code,
        ])->assertOk();

        $referee = User::query()->where('phone', '+989129876543')->firstOrFail();
        $this->assertSame($referrer->id, $referee->referred_by_id);
        $this->assertSame(ReferralStatus::Invited, $referee->referral_status);
    }

    public function test_phone_register_with_signup_trigger_rewards_immediately(): void
    {
        $this->setReferralAwardTrigger(ReferralAwardTrigger::Signup);

        $referrer = User::factory()->withWallet(0)->create();

        $this->postJson('/api/auth/phone/send-code', ['phone' => self::PHONE])->assertOk();
        $otp = Cache::get('phone_otp_plain:+989129876543');

        $verify = $this->postJson('/api/auth/phone/verify-code', [
            'phone' => self::PHONE,
            'code' => $otp,
        ])->assertOk();

        $this->postJson('/api/auth/phone/register', [
            'registration_token' => $verify->json('registration_token'),
            'display_name' => 'SignupTriggerUser',
            'gender' => 'Male',
            'birth_date' => '1997-11-11',
            'referral_code' => $referrer->referral_code,
        ])->assertOk();

        $referee = User::query()->where('phone', '+989129876543')->firstOrFail();
        $this->assertSame(ReferralStatus::Rewarded, $referee->referral_status);
        $this->assertSame(0, $this->rewardPlanDays($referrer->fresh(), 'referral_referrer'));
        $this->assertSame(1, app(\App\Services\Referral\ReferralMilestoneService::class)->qualifiedCount($referrer->fresh()));
    }
}
