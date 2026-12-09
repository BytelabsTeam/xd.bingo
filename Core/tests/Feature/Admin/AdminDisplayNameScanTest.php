<?php

namespace Tests\Feature\Admin;

use App\Enums\AccountStatus;
use App\Models\User;
use App\Services\Account\MemberReadModelCacheInvalidator;
use App\Services\Miniapp\MiniappBootstrapCacheInvalidator;
use Mockery;

class AdminDisplayNameScanTest extends AdminTestCase
{
    public function test_scan_returns_only_active_non_admin_names_failing_charset_ignoring_spaces(): void
    {
        $weird = User::factory()->create([
            'display_name' => 'Ali123',
            'is_admin' => false,
            'account_status' => AccountStatus::Active,
        ]);
        $symbol = User::factory()->create([
            'display_name' => 'علی!',
            'is_admin' => false,
            'account_status' => AccountStatus::Active,
        ]);
        User::factory()->create([
            'display_name' => 'Ali Reza',
            'is_admin' => false,
            'account_status' => AccountStatus::Active,
        ]);
        User::factory()->create([
            'display_name' => 'سارا',
            'is_admin' => false,
            'account_status' => AccountStatus::Active,
        ]);
        User::factory()->create([
            'display_name' => 'BadName!',
            'is_admin' => true,
            'account_status' => AccountStatus::Active,
        ]);
        User::factory()->create([
            'display_name' => 'Suspended!',
            'is_admin' => false,
            'account_status' => AccountStatus::Suspended,
        ]);
        User::factory()->create([
            'display_name' => 'Deleted!',
            'is_admin' => false,
            'account_status' => AccountStatus::Deleted,
        ]);
        User::factory()->create([
            'display_name' => null,
            'is_admin' => false,
            'account_status' => AccountStatus::Active,
        ]);

        $this->actingAsAdmin();

        $response = $this->postJson('/api/admin/members/display-name-scan')
            ->assertOk()
            ->assertJsonPath('total', 2);

        $ids = collect($response->json('items'))->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$weird->id, $symbol->id], $ids);
    }

    public function test_patch_updates_display_name_and_invalidates_caches(): void
    {
        $member = User::factory()->create([
            'display_name' => 'Ali123',
            'is_admin' => false,
            'account_status' => AccountStatus::Active,
        ]);

        $memberCaches = Mockery::mock(MemberReadModelCacheInvalidator::class);
        $memberCaches->shouldReceive('forgetForUser')->once()->with($member->id);
        $this->app->instance(MemberReadModelCacheInvalidator::class, $memberCaches);

        $bootstrapCaches = Mockery::mock(MiniappBootstrapCacheInvalidator::class);
        $bootstrapCaches->shouldReceive('refreshProfileAndBootstrap')->once();
        $this->app->instance(MiniappBootstrapCacheInvalidator::class, $bootstrapCaches);

        $this->actingAsAdmin();

        $this->patchJson("/api/admin/members/{$member->id}/display-name", [
            'display_name' => '  Ada  ',
        ])
            ->assertOk()
            ->assertJsonPath('id', $member->id)
            ->assertJsonPath('display_name', 'Ada');

        $this->assertSame('Ada', $member->fresh()->display_name);
    }

    public function test_patch_rejects_invalid_display_name(): void
    {
        $member = User::factory()->create([
            'display_name' => 'Ali123',
            'is_admin' => false,
            'account_status' => AccountStatus::Active,
        ]);

        $this->actingAsAdmin();

        $this->patchJson("/api/admin/members/{$member->id}/display-name", [
            'display_name' => 'Ali Reza',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['display_name']);

        $this->assertSame('Ali123', $member->fresh()->display_name);
    }

    public function test_patch_returns_not_found_for_suspended_member(): void
    {
        $member = User::factory()->create([
            'display_name' => 'Ali123',
            'is_admin' => false,
            'account_status' => AccountStatus::Suspended,
        ]);

        $this->actingAsAdmin();

        $this->patchJson("/api/admin/members/{$member->id}/display-name", [
            'display_name' => 'Ada',
        ])->assertNotFound();

        $this->assertSame('Ali123', $member->fresh()->display_name);
    }
}
