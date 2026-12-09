<?php

namespace Tests\Feature\Integration;

use App\Enums\AccountStatus;
use App\Enums\Platform;
use App\Models\User;
use App\Models\UserPlatform;
use App\Services\Observability\NahsenasMetrics;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;
use Mockery;
use Tests\Concerns\IntegrationTestHelpers;
use Tests\Concerns\MemberPlatformTestHelpers;
use Tests\TestCase;

class IntegrationMemberTokenTest extends TestCase
{
    use IntegrationTestHelpers;
    use MemberPlatformTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
        config(['broadcasting.default' => 'log']);
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_integration_backend_can_mint_member_token(): void
    {
        $user = $this->createLinkedUser(Platform::Bale, 'bale-member-token');

        $response = $this->postJson('/api/account/member-token', [], $this->baleHeaders('bale-member-token'));

        $response->assertOk()
            ->assertJsonStructure(['token', 'member' => ['id', 'platforms']])
            ->assertJsonPath('member.id', $user->id);

        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_id' => $user->id,
            'name' => 'api',
        ]);
    }

    public function test_mint_member_token_advances_last_active_at(): void
    {
        $staleActive = now()->subDays(5);
        $user = User::factory()->create(['last_active_at' => $staleActive]);
        UserPlatform::query()->create([
            'user_id' => $user->id,
            'platform' => Platform::Telegram,
            'external_user_id' => 'tg-mint-last-active',
            'linked_at' => now(),
            'last_seen_at' => now(),
        ]);

        $this->postJson('/api/account/member-token', [], $this->telegramHeaders('tg-mint-last-active'))
            ->assertOk();

        $user->refresh();
        $this->assertNotNull($user->last_active_at);
        $this->assertTrue(
            $user->last_active_at->greaterThan($staleActive),
            'MiniApp member-token mint must count as real activity.',
        );
    }

    public function test_telegram_integration_can_mint_member_token(): void
    {
        $user = $this->createLinkedUser(Platform::Telegram, 'tg-member-token');

        $this->postJson('/api/account/member-token', [], $this->telegramHeaders('tg-member-token'))
            ->assertOk()
            ->assertJsonPath('member.id', $user->id);
    }

    public function test_rubika_integration_can_mint_member_token(): void
    {
        $user = $this->createLinkedUser(Platform::Rubika, 'rubika-member-token');

        $this->postJson('/api/account/member-token', [], $this->rubikaHeaders('rubika-member-token'))
            ->assertOk()
            ->assertJsonPath('member.id', $user->id);
    }

    public function test_mint_with_member_sync_registers_new_user(): void
    {
        $response = $this->postJson('/api/account/member-token', [
            'member_sync' => [
                'profile_snapshot' => [
                    'display_name' => 'Mini App User',
                ],
            ],
        ], $this->telegramHeaders('tg-new-member-sync'));

        $response->assertOk()
            ->assertJsonPath('member.display_name', 'Mini App User');

        $this->assertDatabaseHas('user_platforms', [
            'platform' => Platform::Telegram->value,
            'external_user_id' => 'tg-new-member-sync',
        ]);
    }

    public function test_mint_without_acting_user_header_returns_unauthorized(): void
    {
        $this->postJson('/api/account/member-token', [], [
            'Authorization' => 'Bearer '.self::BALE_SECRET,
            'Accept' => 'application/json',
        ])->assertUnauthorized();
    }

    public function test_mint_with_invalid_integration_secret_returns_unauthorized(): void
    {
        $this->postJson('/api/account/member-token', [], [
            'Authorization' => 'Bearer wrong-secret',
            'X-Acting-External-User-Id' => 'bale-invalid',
            'Accept' => 'application/json',
        ])->assertUnauthorized();
    }

    public function test_mint_with_sanctum_token_returns_integration_required(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/account/member-token')
            ->assertForbidden()
            ->assertJsonPath('code', 'auth.integration_required');
    }

    public function test_suspended_account_cannot_mint_member_token(): void
    {
        $user = User::factory()->create(['account_status' => AccountStatus::Suspended]);
        UserPlatform::query()->create([
            'user_id' => $user->id,
            'platform' => Platform::Bale,
            'external_user_id' => 'bale-suspended-member',
            'linked_at' => now(),
            'last_seen_at' => now(),
        ]);

        $this->postJson('/api/account/member-token', [], $this->baleHeaders('bale-suspended-member'))
            ->assertForbidden();
    }

    public function test_mint_increments_member_token_metric_with_platform_label(): void
    {
        $this->createLinkedUser(Platform::Telegram, 'tg-metric-mint');

        $metrics = Mockery::mock(NahsenasMetrics::class)->makePartial();
        $metrics->shouldReceive('enabled')->andReturn(true);
        $metrics->shouldReceive('incrementIntegrationMemberTokenMinted')
            ->once()
            ->with('telegram', 'ok');
        $this->app->instance(NahsenasMetrics::class, $metrics);

        $this->postJson('/api/account/member-token', [], $this->telegramHeaders('tg-metric-mint'))
            ->assertOk();
    }

    public function test_minted_token_can_access_member_rest_routes_with_x_platform(): void
    {
        Log::spy();

        $this->createLinkedUser(Platform::Bale, 'bale-rest-direct');
        $token = $this->mintMemberToken('bale-rest-direct', Platform::Bale);

        $headers = $this->sanctumHeaders($token, 'Bale');

        $this->getJson('/api/account/me', $headers)->assertOk();
        $this->getJson('/api/plans/me', $headers)->assertOk();

        $this->assertClientPlatformWasLogged('bale');
    }

    public function test_minted_token_without_x_platform_defaults_active_platform_to_web(): void
    {
        $user = $this->createLinkedUser(Platform::Telegram, 'tg-no-header', Platform::Telegram);
        $token = $this->mintMemberToken('tg-no-header', Platform::Telegram);

        $this->getJson('/api/account/me', $this->sanctumHeaders($token))
            ->assertOk();

        $this->assertSame(Platform::Web, $user->fresh()->active_platform);
    }

    public function test_minted_token_rejects_unlinked_x_platform(): void
    {
        $this->createLinkedUser(Platform::Telegram, 'tg-wrong-platform');
        $token = $this->mintMemberToken('tg-wrong-platform', Platform::Telegram);

        $this->getJson('/api/account/me', $this->sanctumHeaders($token, 'bale'))
            ->assertUnprocessable()
            ->assertJsonPath('code', 'account.platform_not_linked');
    }

    public function test_minted_token_can_authorize_broadcasting(): void
    {
        $user = $this->createLinkedUser(Platform::Bale, 'bale-broadcast');
        $token = $this->mintMemberToken('bale-broadcast', Platform::Bale);

        $this->postJson('/api/broadcasting/auth', [
            'channel_name' => 'private-user.'.$user->id,
            'socket_id' => '123.456',
        ], $this->sanctumHeaders($token, 'Bale'))->assertOk();
    }

    public function test_minted_token_can_fetch_realtime_config(): void
    {
        $user = $this->createLinkedUser(Platform::Telegram, 'tg-realtime-config');
        $token = $this->mintMemberToken('tg-realtime-config', Platform::Telegram);

        $this->getJson('/api/realtime/config', $this->sanctumHeaders($token, 'telegram'))
            ->assertOk()
            ->assertJsonPath('user_channel', 'user.'.$user->id);
    }

    public function test_re_mint_does_not_revoke_previous_member_token(): void
    {
        $user = $this->createLinkedUser(Platform::Bale, 'bale-rotate-member');

        $firstToken = $this->mintMemberToken('bale-rotate-member', Platform::Bale);
        $secondToken = $this->mintMemberToken('bale-rotate-member', Platform::Bale);

        $this->assertNotSame($firstToken, $secondToken);
        $this->assertSame(2, PersonalAccessToken::query()
            ->where('tokenable_id', $user->id)
            ->where('name', 'api')
            ->count());
        $this->assertNotNull(PersonalAccessToken::findToken($firstToken));
        $this->assertNotNull(PersonalAccessToken::findToken($secondToken));

        $this->getJson('/api/account/me', $this->sanctumHeaders($firstToken, 'bale'))->assertOk();
    }

    public function test_minted_token_switches_client_platform_on_subsequent_requests(): void
    {
        Log::spy();

        $user = $this->createLinkedUser(Platform::Telegram, 'tg-switch-token', Platform::Telegram);
        $this->linkPlatform($user, Platform::Bale, 'bale-switch-token');
        $token = $this->mintMemberToken('tg-switch-token', Platform::Telegram);

        $this->getJson('/api/account/me', $this->sanctumHeaders($token, 'telegram'))->assertOk();
        $this->assertClientPlatformWasLogged('telegram');

        $this->getJson('/api/account/me', $this->sanctumHeaders($token, 'bale'))->assertOk();
        $this->assertClientPlatformWasLogged('bale');
        $this->assertSame(Platform::Bale, $user->fresh()->active_platform);
    }

    private function mintMemberToken(string $externalUserId, Platform $platform = Platform::Bale): string
    {
        $headers = match ($platform) {
            Platform::Telegram => $this->telegramHeaders($externalUserId),
            Platform::Rubika => $this->rubikaHeaders($externalUserId),
            default => $this->baleHeaders($externalUserId),
        };

        $response = $this->postJson('/api/account/member-token', [], $headers);
        $response->assertOk();

        return (string) $response->json('token');
    }
}
