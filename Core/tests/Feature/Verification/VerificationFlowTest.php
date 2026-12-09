<?php

namespace Tests\Feature\Verification;

use App\Enums\ProductSettingKey;
use App\Enums\VerificationStatus;
use App\Models\ProductSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\PlanTestHelpers;
use Tests\TestCase;

class VerificationFlowTest extends TestCase
{
    use PlanTestHelpers;
    use RefreshDatabase;

    public function test_submit_verification(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/verification/start')->assertOk();

        $this->postJson('/api/verification/submit', [
            'national_id' => '1234567890',
            'birth_date' => '1990-01-15',
        ])->assertOk()
            ->assertJsonPath('status', VerificationStatus::Verified->value);

        $this->assertSame(VerificationStatus::Verified, $user->fresh()->verification_status);
    }

    public function test_verification_grants_coins_when_configured(): void
    {
        ProductSetting::query()->updateOrCreate(
            ['key' => ProductSettingKey::VerificationRewardPlanDays->value],
            ['value' => ['v' => 25], 'updated_at' => now()],
        );
        Cache::forget('product_settings:all');

        $user = User::factory()->withWallet(0)->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/verification/start')->assertOk();
        $this->postJson('/api/verification/submit', [
            'national_id' => '1234567890',
            'birth_date' => '1990-01-15',
        ])->assertOk();

        $this->assertSame(25, $this->rewardPlanDays($user->fresh(), 'verification'));
    }

    public function test_verification_does_not_grant_when_reward_is_zero(): void
    {
        ProductSetting::query()->updateOrCreate(
            ['key' => ProductSettingKey::VerificationRewardPlanDays->value],
            ['value' => ['v' => 0], 'updated_at' => now()],
        );
        Cache::forget('product_settings:all');

        $user = User::factory()->withWallet(0)->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/verification/start')->assertOk();
        $this->postJson('/api/verification/submit', [
            'national_id' => '1234567890',
            'birth_date' => '1990-01-15',
        ])->assertOk();

        $this->assertSame(0, $this->rewardPlanDays($user->fresh(), 'verification'));
    }

    public function test_already_verified_user_cannot_submit_again(): void
    {
        ProductSetting::query()->updateOrCreate(
            ['key' => ProductSettingKey::VerificationRewardPlanDays->value],
            ['value' => ['v' => 25], 'updated_at' => now()],
        );
        Cache::forget('product_settings:all');

        $user = User::factory()->withWallet(25)->create([
            'verification_status' => VerificationStatus::Verified,
        ]);
        Sanctum::actingAs($user);

        $this->postJson('/api/verification/submit', [
            'national_id' => '1234567890',
            'birth_date' => '1990-01-15',
        ])->assertStatus(422);
    }
}
