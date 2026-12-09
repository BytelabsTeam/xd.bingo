<?php

namespace Tests\Feature\Admin;

use App\Enums\AccountStatus;
use App\Enums\MemberEventType;
use App\Enums\Platform;
use App\Models\AdminLoginVerification;
use App\Models\User;
use App\Models\UserPlatform;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;

class AdminAuthTest extends AdminTestCase
{
    public function test_admin_otp_send_and_verify_returns_token(): void
    {
        Http::fake([
            'https://telegram-integration.test/webhook' => Http::response('', 200),
        ]);

        $admin = $this->createAdminLinked('99887701');

        $send = $this->postJson('/api/admin/auth/otp/send', [
            'external_user_id' => '99887701',
        ]);

        $send->assertOk()
            ->assertJsonStructure(['expires_at', 'retry_after_seconds', 'debug_code']);

        $code = $send->json('debug_code');
        $this->assertNotEmpty($code);

        Http::assertSent(fn ($request) => $request->url() === 'https://telegram-integration.test/webhook'
            && ($request['event_type'] ?? null) === MemberEventType::AdminLoginOtp->value
            && ($request['external_user_id'] ?? null) === '99887701'
            && ($request['data']['code'] ?? null) === $code);

        $verify = $this->postJson('/api/admin/auth/otp/verify', [
            'external_user_id' => '99887701',
            'code' => $code,
        ]);

        $verify->assertOk()
            ->assertJsonStructure(['token', 'admin' => ['id', 'display_name']])
            ->assertJsonPath('admin.id', $admin->id);

        $this->assertDatabaseMissing('admin_login_verifications', [
            'user_id' => $admin->id,
        ]);
    }

    public function test_admin_otp_send_rejects_unknown_external_user_id(): void
    {
        $this->postJson('/api/admin/auth/otp/send', [
            'external_user_id' => 'missing-chat',
        ])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'auth.admin_login_not_found');
    }

    public function test_admin_otp_send_rejects_non_admin(): void
    {
        $member = User::factory()->create(['is_admin' => false]);
        UserPlatform::query()->create([
            'user_id' => $member->id,
            'platform' => Platform::Telegram,
            'external_user_id' => '55443322',
            'linked_at' => now(),
            'last_seen_at' => now(),
        ]);

        $this->postJson('/api/admin/auth/otp/send', [
            'external_user_id' => '55443322',
        ])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'auth.admin_login_not_found');
    }

    public function test_admin_otp_verify_rejects_wrong_code(): void
    {
        Http::fake([
            'https://telegram-integration.test/webhook' => Http::response('', 200),
        ]);

        $this->createAdminLinked('11223344');

        $this->postJson('/api/admin/auth/otp/send', [
            'external_user_id' => '11223344',
        ])->assertOk();

        $this->postJson('/api/admin/auth/otp/verify', [
            'external_user_id' => '11223344',
            'code' => '00000',
        ])->assertUnprocessable();

        $this->assertSame(1, AdminLoginVerification::query()->count());
    }

    public function test_admin_otp_verify_rejects_expired_code(): void
    {
        $admin = $this->createAdminLinked('66778899');

        AdminLoginVerification::query()->create([
            'user_id' => $admin->id,
            'external_user_id' => '66778899',
            'platform' => Platform::Telegram,
            'code_hash' => Hash::make('12345'),
            'expires_at' => now()->subMinute(),
            'attempts' => 0,
        ]);

        $this->postJson('/api/admin/auth/otp/verify', [
            'external_user_id' => '66778899',
            'code' => '12345',
        ])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'auth.verification_code_expired');
    }

    public function test_admin_otp_send_omits_debug_code_in_production_without_mock(): void
    {
        Http::fake([
            'https://telegram-integration.test/webhook' => Http::response('', 200),
        ]);

        $this->app['env'] = 'production';
        config(['nahsenas.otp_mock' => false]);

        $this->createAdminLinked('90909090');

        $this->postJson('/api/admin/auth/otp/send', [
            'external_user_id' => '90909090',
        ])
            ->assertOk()
            ->assertJsonMissing(['debug_code']);
    }

    public function test_non_admin_cannot_access_admin_routes(): void
    {
        $member = User::factory()->create(['is_admin' => false]);
        Sanctum::actingAs($member);

        $this->getJson('/api/admin/settings')->assertForbidden();
    }

    public function test_admin_can_access_settings(): void
    {
        $this->seed(ProductSettingsSeeder::class);
        $this->actingAsAdmin();

        $this->getJson('/api/admin/settings')
            ->assertOk()
            ->assertJsonStructure(['onboarding', 'referral', 'discovery', 'matching', 'ai']);
    }

    public function test_account_me_includes_is_admin_for_admin_user(): void
    {
        $admin = $this->createAdmin();
        Sanctum::actingAs($admin);

        $this->getJson('/api/account/me')
            ->assertOk()
            ->assertJsonPath('is_admin', true);
    }

    public function test_email_password_admin_login_route_removed(): void
    {
        $this->postJson('/api/admin/auth/login', [
            'email' => 'ops@nahsenas.local',
            'password' => 'password123',
        ])->assertNotFound();
    }

    private function createAdminLinked(string $externalUserId): User
    {
        $admin = $this->createAdmin([
            'account_status' => AccountStatus::Active,
        ]);

        UserPlatform::query()->create([
            'user_id' => $admin->id,
            'platform' => Platform::Telegram,
            'external_user_id' => $externalUserId,
            'linked_at' => now(),
            'last_seen_at' => now(),
        ]);

        return $admin;
    }
}
