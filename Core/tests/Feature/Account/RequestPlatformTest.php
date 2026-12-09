<?php

namespace Tests\Feature\Account;

use App\Enums\Platform;
use App\Models\User;
use App\Support\MemberTokenAbility;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\IntegrationTestHelpers;
use Tests\Concerns\MemberPlatformTestHelpers;
use Tests\TestCase;

class RequestPlatformTest extends TestCase
{
    use IntegrationTestHelpers;
    use MemberPlatformTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
    }

    public function test_web_sanctum_without_header_defaults_to_web(): void
    {
        Log::spy();

        $user = User::factory()->create([
            'active_platform' => Platform::Web,
        ]);
        $this->linkPlatform($user, Platform::Web, 'web-user-1');

        Sanctum::actingAs($user);

        $this->getJson('/api/account/me')
            ->assertOk();

        $this->assertSame(Platform::Web, $user->fresh()->active_platform);
        $this->assertClientPlatformWasLogged('web');
    }

    public function test_mini_app_token_with_x_platform_updates_active_platform(): void
    {
        Log::spy();

        $user = User::factory()->create([
            'active_platform' => Platform::Web,
        ]);
        $this->linkPlatform($user, Platform::Telegram, 'tg-platform-1');

        Sanctum::actingAs($user);

        $this->getJson('/api/account/me', [
            'X-Platform' => 'telegram',
            'Accept' => 'application/json',
        ])->assertOk();

        $this->assertSame(Platform::Telegram, $user->fresh()->active_platform);
        $this->assertClientPlatformWasLogged('telegram');
    }

    public function test_x_platform_without_link_returns_platform_not_linked(): void
    {
        $user = User::factory()->create([
            'active_platform' => Platform::Web,
        ]);

        Sanctum::actingAs($user);

        $this->getJson('/api/account/me', [
            'X-Platform' => 'Bale',
            'Accept' => 'application/json',
        ])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'account.platform_not_linked');
    }

    public function test_integration_proxy_works_without_x_platform(): void
    {
        Log::spy();

        $user = $this->createLinkedUser(Platform::Bale, 'bale-proxy-1');

        $this->getJson('/api/account/me', $this->baleHeaders('bale-proxy-1'))
            ->assertOk()
            ->assertJsonPath('id', $user->id);

        $this->assertClientPlatformWasLogged('bale');
    }

    public function test_x_platform_header_is_case_insensitive(): void
    {
        $user = User::factory()->create([
            'active_platform' => Platform::Web,
        ]);
        $this->linkPlatform($user, Platform::Telegram, 'tg-case-1');

        Sanctum::actingAs($user);

        $this->getJson('/api/account/me', [
            'X-Platform' => 'TELEGRAM',
            'Accept' => 'application/json',
        ])->assertOk();

        $this->assertSame(Platform::Telegram, $user->fresh()->active_platform);
    }

    public function test_invalid_x_platform_returns_error(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/account/me', [
            'X-Platform' => 'whatsapp',
            'Accept' => 'application/json',
        ])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'account.invalid_platform');
    }

    public function test_rubika_x_platform_updates_active_platform(): void
    {
        Log::spy();

        $user = User::factory()->create(['active_platform' => Platform::Web]);
        $this->linkPlatform($user, Platform::Rubika, 'rubika-1');

        Sanctum::actingAs($user);

        $this->getJson('/api/account/me', ['X-Platform' => 'rubika'])->assertOk();

        $this->assertSame(Platform::Rubika, $user->fresh()->active_platform);
        $this->assertClientPlatformWasLogged('rubika');
    }

    public function test_explicit_web_header_updates_active_platform(): void
    {
        $user = User::factory()->create(['active_platform' => Platform::Telegram]);
        $this->linkPlatform($user, Platform::Telegram, 'tg-web-switch');

        Sanctum::actingAs($user);

        $this->getJson('/api/account/me', ['X-Platform' => 'web'])->assertOk();

        $this->assertSame(Platform::Web, $user->fresh()->active_platform);
    }

    public function test_user_can_switch_platform_across_requests(): void
    {
        $user = User::factory()->create(['active_platform' => Platform::Web]);
        $this->linkPlatform($user, Platform::Telegram, 'tg-switch');
        $this->linkPlatform($user, Platform::Bale, 'bale-switch');

        Sanctum::actingAs($user);

        $this->getJson('/api/account/me', ['X-Platform' => 'telegram'])->assertOk();
        $this->assertSame(Platform::Telegram, $user->fresh()->active_platform);

        $this->getJson('/api/account/me', ['X-Platform' => 'bale'])->assertOk();
        $this->assertSame(Platform::Bale, $user->fresh()->active_platform);
    }

    public function test_integration_secret_platform_used_even_when_x_platform_sent(): void
    {
        Log::spy();

        $user = $this->createLinkedUser(Platform::Telegram, 'tg-proxy-header');

        $headers = array_merge($this->telegramHeaders('tg-proxy-header'), [
            'X-Platform' => 'bale',
        ]);

        $this->getJson('/api/account/me', $headers)
            ->assertOk()
            ->assertJsonPath('id', $user->id);

        $this->assertClientPlatformWasLogged('telegram');
    }

    public function test_telegram_integration_proxy_records_telegram_client_platform(): void
    {
        Log::spy();

        $this->createLinkedUser(Platform::Telegram, 'tg-proxy-metrics');

        $this->getJson('/api/plans/me', $this->telegramHeaders('tg-proxy-metrics'))
            ->assertOk();

        $this->assertClientPlatformWasLogged('telegram');
    }

    public function test_bridge_token_is_not_blocked_by_request_platform_middleware(): void
    {
        $user = $this->createLinkedUser(Platform::Bale, 'bale-bridge-platform');
        $token = $user->createToken(MemberTokenAbility::BRIDGE_NAME, [MemberTokenAbility::REALTIME_CONNECT])->plainTextToken;

        $this->getJson('/api/realtime/config', $this->sanctumHeaders($token, 'bale'))
            ->assertOk();
    }
}
