<?php

namespace Tests\Unit\Services\Admin;

use App\Enums\Platform;
use App\Exceptions\BusinessRuleException;
use App\Models\User;
use App\Models\UserPlatform;
use App\Services\Admin\AdminAdminsService;
use App\Services\Admin\AdminOtpAuthService;
use App\Support\ApiErrorCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AdminOtpAuthServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_send_throws_when_platform_link_missing(): void
    {
        $service = app(AdminOtpAuthService::class);

        try {
            $service->send('no-such-chat', Platform::Telegram);
            $this->fail('Expected BusinessRuleException');
        } catch (BusinessRuleException $e) {
            $this->assertSame(ApiErrorCode::AuthAdminLoginNotFound->value, $e->errorCode);
        }
    }

    public function test_send_dispatches_otp_webhook_for_admin(): void
    {
        Http::fake([
            'https://telegram-integration.test/webhook' => Http::response('', 200),
        ]);

        $admin = User::factory()->create(['is_admin' => true]);
        UserPlatform::query()->create([
            'user_id' => $admin->id,
            'platform' => Platform::Telegram,
            'external_user_id' => '424242',
            'linked_at' => now(),
            'last_seen_at' => now(),
        ]);

        $response = app(AdminOtpAuthService::class)->send('424242', Platform::Telegram);

        $this->assertArrayHasKey('expires_at', $response);
        $this->assertArrayHasKey('debug_code', $response);

        Http::assertSent(fn ($request) => ($request['event_type'] ?? null) === 'AdminLoginOtp'
            && ($request['data']['code'] ?? null) === $response['debug_code']);
    }
}
