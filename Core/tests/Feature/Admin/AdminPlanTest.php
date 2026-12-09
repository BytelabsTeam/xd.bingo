<?php

namespace Tests\Feature\Admin;

use App\Enums\PlanAccess;
use App\Enums\PlanFeatureKey;
use App\Enums\SubscriptionStatus;
use App\Models\User;
use Database\Seeders\ProductSettingsSeeder;
use Tests\Concerns\PlanTestHelpers;

class AdminPlanTest extends AdminTestCase
{
    use PlanTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
    }

    public function test_admin_can_list_and_update_plan(): void
    {
        $this->actingAsAdmin();
        $plan = $this->planByCode('pro');

        $this->getJson('/api/admin/plans')->assertOk()->assertJsonFragment(['code' => 'pro']);

        $this->putJson("/api/admin/plans/{$plan->id}", ['name' => 'Pro Plus'])
            ->assertOk()
            ->assertJsonPath('name', 'Pro Plus');
    }

    public function test_admin_can_upsert_entitlement(): void
    {
        $this->actingAsAdmin();
        $plan = $this->planByCode('free');

        $this->putJson("/api/admin/plans/{$plan->id}/entitlements", [
            'feature_key' => PlanFeatureKey::LikeSend->value,
            'access' => PlanAccess::Quota->value,
            'quota_limit' => 4,
        ])->assertOk();

        $this->assertDatabaseHas('plan_entitlements', [
            'plan_id' => $plan->id,
            'feature_key' => PlanFeatureKey::LikeSend->value,
            'quota_limit' => 4,
        ]);
    }

    public function test_admin_grant_and_revoke(): void
    {
        $member = User::factory()->create();
        $this->actingAsAdmin();

        $this->postJson("/api/admin/plans/members/{$member->id}/grant", [
            'plan_id' => $this->planByCode('plus')->id,
            'ends_at' => now()->addDays(10)->toIso8601String(),
        ])->assertCreated();

        $this->assertDatabaseHas('member_subscriptions', [
            'user_id' => $member->id,
            'plan_id' => $this->planByCode('plus')->id,
            'status' => SubscriptionStatus::Active->value,
        ]);

        $this->postJson("/api/admin/plans/members/{$member->id}/revoke")
            ->assertOk();

        $this->assertDatabaseMissing('member_subscriptions', [
            'user_id' => $member->id,
            'status' => SubscriptionStatus::Active->value,
        ]);
    }
}
