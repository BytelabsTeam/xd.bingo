<?php

namespace Tests\Feature\Admin;

use App\Enums\AccountStatus;
use App\Models\User;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;

class AdminAdminsTest extends AdminTestCase
{
    public function test_lists_admins(): void
    {
        $admin = $this->createAdmin(['display_name' => 'Ops Admin']);
        $this->actingAsAdmin($admin);
        User::factory()->create([
            'is_admin' => true,
            'display_name' => 'Second Admin',
            'account_status' => AccountStatus::Active,
        ]);
        User::factory()->create(['is_admin' => false]);

        $this->getJson('/api/admin/admins')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonFragment(['id' => $admin->id, 'display_name' => 'Ops Admin']);
    }

    public function test_grants_admin_access(): void
    {
        $this->actingAsAdmin();
        $member = User::factory()->create([
            'is_admin' => false,
            'display_name' => 'Future Admin',
        ]);

        $this->postJson('/api/admin/admins', [
            'user_id' => $member->id,
        ])
            ->assertCreated()
            ->assertJsonPath('id', $member->id)
            ->assertJsonPath('is_admin', true);

        $this->assertTrue($member->fresh()->is_admin);
    }

    public function test_grant_rejects_existing_admin(): void
    {
        $this->actingAsAdmin();
        $other = User::factory()->create(['is_admin' => true]);

        $this->postJson('/api/admin/admins', [
            'user_id' => $other->id,
        ])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'auth.admin_already_admin');
    }

    public function test_revokes_admin_and_deletes_tokens(): void
    {
        $actor = $this->actingAsAdmin();
        $target = User::factory()->create(['is_admin' => true]);
        $token = $target->createToken('admin-api')->accessToken;
        $this->assertInstanceOf(PersonalAccessToken::class, $token);

        $this->deleteJson("/api/admin/admins/{$target->id}")
            ->assertOk()
            ->assertJsonPath('self_revoked', false);

        $this->assertFalse($target->fresh()->is_admin);
        $this->assertDatabaseMissing('personal_access_tokens', [
            'tokenable_id' => $target->id,
            'tokenable_type' => User::class,
        ]);
        $this->assertTrue($actor->fresh()->is_admin);
    }

    public function test_cannot_revoke_last_admin(): void
    {
        $admin = $this->actingAsAdmin();

        $this->deleteJson("/api/admin/admins/{$admin->id}")
            ->assertUnprocessable()
            ->assertJsonPath('code', 'auth.cannot_revoke_last_admin');

        $this->assertTrue($admin->fresh()->is_admin);
    }

    public function test_self_revoke_when_another_admin_exists(): void
    {
        $actor = $this->actingAsAdmin();
        User::factory()->create(['is_admin' => true]);
        $actor->createToken('admin-api');

        $this->deleteJson("/api/admin/admins/{$actor->id}")
            ->assertOk()
            ->assertJsonPath('self_revoked', true)
            ->assertJsonPath('admin', null);

        $this->assertFalse($actor->fresh()->is_admin);
        $this->assertSame(0, $actor->tokens()->count());
    }

    public function test_non_admin_cannot_manage_admins(): void
    {
        $member = User::factory()->create(['is_admin' => false]);
        Sanctum::actingAs($member);

        $this->getJson('/api/admin/admins')->assertForbidden();
        $this->postJson('/api/admin/admins', ['user_id' => $member->id])->assertForbidden();
    }

    public function test_unauthenticated_cannot_manage_admins(): void
    {
        $this->getJson('/api/admin/admins')->assertUnauthorized();
    }
}
