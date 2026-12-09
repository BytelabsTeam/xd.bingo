<?php

namespace Tests\Feature\Integration;

use App\Enums\ReferralAwardTrigger;
use App\Enums\ReferralStatus;
use App\Enums\ProductSettingKey;
use App\Models\ProductSetting;
use App\Models\User;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\IntegrationTestHelpers;
use Tests\Concerns\PlanTestHelpers;
use Tests\TestCase;

class IntegrationReferralRegisterTest extends TestCase
{
    use IntegrationTestHelpers;
    use PlanTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
        Http::fake();
    }

    public function test_register_attaches_referral_from_member_sync(): void
    {
        $referrer = User::factory()->create();

        $response = $this->withHeaders($this->baleHeaders('bale-ref-new'))
            ->json('GET', '/api/account/me', $this->memberSyncBody([
                'referral_code' => $referrer->referral_code,
            ]));

        $response->assertOk();

        $referee = User::query()->findOrFail($response->json('id'));
        $this->assertSame($referrer->id, $referee->referred_by_id);
        $this->assertSame(ReferralStatus::Invited, $referee->referral_status);
    }

    public function test_register_with_signup_trigger_rewards_immediately(): void
    {
        ProductSetting::query()->updateOrCreate(
            ['key' => ProductSettingKey::ReferralAwardTrigger->value],
            ['value' => ['v' => ReferralAwardTrigger::Signup->value], 'updated_at' => now()],
        );
        Cache::forget('product_settings:all');

        $referrer = User::factory()->withWallet(0)->create();

        $response = $this->withHeaders($this->telegramHeaders('tg-ref-signup'))
            ->json('GET', '/api/account/me', $this->memberSyncBody([
                'referral_code' => $referrer->referral_code,
            ]));

        $response->assertOk();

        $referee = User::query()->findOrFail($response->json('id'));
        $this->assertSame(ReferralStatus::Rewarded, $referee->referral_status);
        $this->assertSame(0, $this->rewardPlanDays($referrer->fresh(), 'referral_referrer'));
        $this->assertSame(1, app(\App\Services\Referral\ReferralMilestoneService::class)->qualifiedCount($referrer->fresh()));
    }

    public function test_sync_ignores_referral_code_after_register(): void
    {
        $referrer = User::factory()->create();
        $other = User::factory()->create();

        $first = $this->withHeaders($this->rubikaHeaders('rubika-ref-ignore'))
            ->json('GET', '/api/account/me', $this->memberSyncBody([
                'referral_code' => $referrer->referral_code,
            ]))
            ->assertOk();

        $this->withHeaders($this->rubikaHeaders('rubika-ref-ignore'))
            ->json('GET', '/api/account/me', $this->memberSyncBody([
                'referral_code' => $other->referral_code,
            ]))
            ->assertOk();

        $user = User::query()->findOrFail($first->json('id'));
        $this->assertSame($referrer->id, $user->referred_by_id);
    }

    public function test_register_ignores_invalid_referral_code(): void
    {
        $response = $this->withHeaders($this->baleHeaders('bale-ref-invalid'))
            ->json('GET', '/api/account/me', $this->memberSyncBody([
                'referral_code' => 'BADCODE',
            ]));

        $response->assertOk();

        $user = User::query()->findOrFail($response->json('id'));
        $this->assertNull($user->referred_by_id);
        $this->assertNull($user->referral_status);
    }
}
