<?php

namespace Tests\Unit\Services\Admin;

use App\Exceptions\BusinessRuleException;
use App\Models\User;
use App\Services\Admin\AdminAdminsService;
use App\Support\ApiErrorCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAdminsServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_grant_and_revoke_with_token_cleanup(): void
    {
        $service = app(AdminAdminsService::class);
        $actor = User::factory()->create(['is_admin' => true]);
        $member = User::factory()->create(['is_admin' => false]);
        $member->createToken('api');

        $granted = $service->grant($member->id);
        $this->assertTrue($granted->resource->is_admin);

        $result = $service->revoke($member->fresh(), $actor);

        $this->assertFalse($result['self_revoked']);
        $this->assertFalse($member->fresh()->is_admin);
        $this->assertSame(0, $member->tokens()->count());
    }

    public function test_cannot_revoke_last_admin(): void
    {
        $service = app(AdminAdminsService::class);
        $admin = User::factory()->create(['is_admin' => true]);

        try {
            $service->revoke($admin, $admin);
            $this->fail('Expected BusinessRuleException');
        } catch (BusinessRuleException $e) {
            $this->assertSame(ApiErrorCode::AuthCannotRevokeLastAdmin->value, $e->errorCode);
        }

        $this->assertTrue($admin->fresh()->is_admin);
    }

    public function test_grant_rejects_existing_admin(): void
    {
        $service = app(AdminAdminsService::class);
        $admin = User::factory()->create(['is_admin' => true]);

        try {
            $service->grant($admin->id);
            $this->fail('Expected BusinessRuleException');
        } catch (BusinessRuleException $e) {
            $this->assertSame(ApiErrorCode::AuthAdminAlreadyAdmin->value, $e->errorCode);
        }
    }
}
