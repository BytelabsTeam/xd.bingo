<?php

namespace Tests\Feature\Realtime;

use App\Enums\AccountStatus;
use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\Platform;
use App\Models\ChatSession;
use App\Models\User;
use App\Models\UserPlatform;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\IntegrationTestHelpers;
use Tests\TestCase;

class RealtimeBridgeTokenTest extends TestCase
{
    use IntegrationTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
        config(['broadcasting.default' => 'log']);
    }

    public function test_integration_backend_can_mint_bridge_token(): void
    {
        $user = $this->createLinkedUser(Platform::Bale, 'bale-bridge');

        $response = $this->postJson('/api/realtime/token', [], $this->baleHeaders('bale-bridge'));

        $response->assertOk()
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonStructure(['token', 'expires_at', 'realtime' => ['key', 'host', 'user_channel']])
            ->assertJsonPath('realtime.user_channel', 'user.'.$user->id);

        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_id' => $user->id,
            'name' => 'realtime-bridge',
        ]);
    }

    public function test_telegram_integration_can_mint_bridge_token(): void
    {
        $user = $this->createLinkedUser(Platform::Telegram, 'tg-bridge');

        $this->postJson('/api/realtime/token', [], $this->telegramHeaders('tg-bridge'))
            ->assertOk()
            ->assertJsonPath('realtime.user_channel', 'user.'.$user->id);
    }

    public function test_mint_without_acting_user_header_returns_unauthorized(): void
    {
        $this->postJson('/api/realtime/token', [], [
            'Authorization' => 'Bearer '.self::BALE_SECRET,
            'Accept' => 'application/json',
        ])->assertUnauthorized();
    }

    public function test_mint_with_sanctum_token_returns_integration_required(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/realtime/token')
            ->assertForbidden()
            ->assertJsonPath('code', 'auth.integration_required');
    }

    public function test_suspended_account_cannot_mint_bridge_token(): void
    {
        $user = User::factory()->create(['account_status' => AccountStatus::Suspended]);
        UserPlatform::query()->create([
            'user_id' => $user->id,
            'platform' => Platform::Bale,
            'external_user_id' => 'bale-suspended',
            'linked_at' => now(),
            'last_seen_at' => now(),
        ]);

        $this->postJson('/api/realtime/token', [], $this->baleHeaders('bale-suspended'))
            ->assertForbidden();
    }

    public function test_bridge_token_can_authorize_user_channel(): void
    {
        $user = $this->createLinkedUser(Platform::Bale, 'bale-channel');

        $token = $this->mintBridgeToken('bale-channel');

        $this->postJson('/api/broadcasting/auth', [
            'channel_name' => 'private-user.'.$user->id,
            'socket_id' => '123.456',
        ], [
            'Authorization' => 'Bearer '.$token,
            'Accept' => 'application/json',
        ])->assertOk();
    }

    public function test_bridge_token_can_authorize_session_channel(): void
    {
        $user = $this->createLinkedUser(Platform::Bale, 'bale-session');
        $partner = User::factory()->create();
        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::RandomMatch,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $user->id,
            'member_two_id' => $partner->id,
            'started_at' => now(),
        ]);

        $token = $this->mintBridgeToken('bale-session');

        $this->postJson('/api/broadcasting/auth', [
            'channel_name' => 'private-session.'.$session->id,
            'socket_id' => '123.456',
        ], [
            'Authorization' => 'Bearer '.$token,
            'Accept' => 'application/json',
        ])->assertOk();
    }

    public function test_bridge_token_can_fetch_realtime_config(): void
    {
        $user = $this->createLinkedUser(Platform::Bale, 'bale-config');
        $token = $this->mintBridgeToken('bale-config');

        $this->getJson('/api/realtime/config', [
            'Authorization' => 'Bearer '.$token,
            'Accept' => 'application/json',
        ])
            ->assertOk()
            ->assertJsonPath('user_channel', 'user.'.$user->id);
    }

    public function test_bridge_token_cannot_access_member_rest_routes(): void
    {
        $this->createLinkedUser(Platform::Bale, 'bale-rest');
        $token = $this->mintBridgeToken('bale-rest');

        $headers = [
            'Authorization' => 'Bearer '.$token,
            'Accept' => 'application/json',
        ];

        $this->getJson('/api/account/me', $headers)
            ->assertForbidden()
            ->assertJsonPath('code', 'auth.insufficient_token_scope');

        $this->getJson('/api/chat/messages', $headers)
            ->assertForbidden()
            ->assertJsonPath('code', 'auth.insufficient_token_scope');
    }

    public function test_re_mint_revokes_previous_bridge_token(): void
    {
        $user = $this->createLinkedUser(Platform::Bale, 'bale-rotate');

        $firstToken = $this->mintBridgeToken('bale-rotate');
        $secondToken = $this->mintBridgeToken('bale-rotate');

        $this->assertNotSame($firstToken, $secondToken);
        $this->assertSame(1, PersonalAccessToken::query()
            ->where('tokenable_id', $user->id)
            ->where('name', 'realtime-bridge')
            ->count());
        $this->assertNull(PersonalAccessToken::findToken($firstToken));
        $this->assertNotNull(PersonalAccessToken::findToken($secondToken));

        $this->getJson('/api/realtime/config', [
            'Authorization' => 'Bearer '.$secondToken,
            'Accept' => 'application/json',
        ])->assertOk();
    }

    public function test_mint_returns_null_expires_at_non_expiring_token(): void
    {
        $this->createLinkedUser(Platform::Bale, 'bale-ttl');

        $response = $this->postJson('/api/realtime/token', [], $this->baleHeaders('bale-ttl'));

        $response->assertOk()
            ->assertJsonPath('expires_at', null);

        $token = (string) $response->json('token');
        $pat = PersonalAccessToken::findToken($token);
        $this->assertNotNull($pat);
        $this->assertNull($pat->expires_at);
    }

    private function createLinkedUser(Platform $platform, string $externalUserId): User
    {
        $user = User::factory()->create();
        UserPlatform::query()->create([
            'user_id' => $user->id,
            'platform' => $platform,
            'external_user_id' => $externalUserId,
            'linked_at' => now(),
            'last_seen_at' => now(),
        ]);

        return $user;
    }

    private function mintBridgeToken(string $externalUserId): string
    {
        $response = $this->postJson('/api/realtime/token', [], $this->baleHeaders($externalUserId));
        $response->assertOk();

        return (string) $response->json('token');
    }
}
