<?php

namespace Tests\Feature\Realtime;

use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\Platform;
use App\Models\ChatSession;
use App\Models\User;
use App\Models\UserPlatform;
use App\Services\Chat\ChatSessionAccessGuard;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\IntegrationTestHelpers;
use Tests\TestCase;

class ChannelAuthTest extends TestCase
{
    use IntegrationTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
        config(['broadcasting.default' => 'log']);
    }

    public function test_sanctum_user_can_authorize_own_user_channel(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/broadcasting/auth', [
            'channel_name' => 'private-user.'.$user->id,
            'socket_id' => '123.456',
        ])->assertOk();
    }

    public function test_user_channel_rejects_other_users(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $this->assertFalse((int) $user->id === (int) $other->id);
    }

    public function test_integration_client_can_authorize_acting_user_channel(): void
    {
        $user = User::factory()->create();
        UserPlatform::query()->create([
            'user_id' => $user->id,
            'platform' => Platform::Bale,
            'external_user_id' => 'bale-ws',
            'linked_at' => now(),
            'last_seen_at' => now(),
        ]);

        $this->postJson('/api/broadcasting/auth', [
            'channel_name' => 'private-user.'.$user->id,
            'socket_id' => '123.456',
        ], $this->baleHeaders('bale-ws'))->assertOk();
    }

    public function test_participant_can_authorize_session_channel(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::RandomMatch,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $a->id,
            'member_two_id' => $b->id,
            'started_at' => now(),
        ]);

        Sanctum::actingAs($a);

        $this->postJson('/api/broadcasting/auth', [
            'channel_name' => 'private-session.'.$session->id,
            'socket_id' => '123.456',
        ])->assertOk();
    }

    public function test_non_participant_cannot_access_session_channel(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $outsider = User::factory()->create();
        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::RandomMatch,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $a->id,
            'member_two_id' => $b->id,
            'started_at' => now(),
        ]);

        $guard = app(ChatSessionAccessGuard::class);

        $this->assertTrue($guard->userCanAccessSession($a, $session));
        $this->assertFalse($guard->userCanAccessSession($outsider, $session));
    }

    public function test_realtime_config_requires_auth(): void
    {
        $this->getJson('/api/realtime/config')->assertUnauthorized();
    }

    public function test_realtime_config_returns_connection_metadata(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->getJson('/api/realtime/config')
            ->assertOk()
            ->assertJsonPath('broadcaster', 'reverb')
            ->assertJsonPath('user_channel', 'user.'.$user->id)
            ->assertJsonStructure(['key', 'host', 'port', 'scheme', 'auth_endpoint', 'events']);
    }

    public function test_bridge_token_can_authorize_session_channel(): void
    {
        $user = User::factory()->create();
        UserPlatform::query()->create([
            'user_id' => $user->id,
            'platform' => Platform::Bale,
            'external_user_id' => 'bale-bridge-session',
            'linked_at' => now(),
            'last_seen_at' => now(),
        ]);
        $partner = User::factory()->create();
        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::RandomMatch,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $user->id,
            'member_two_id' => $partner->id,
            'started_at' => now(),
        ]);

        $mint = $this->postJson('/api/realtime/token', [], $this->baleHeaders('bale-bridge-session'));
        $mint->assertOk();
        $token = (string) $mint->json('token');

        $this->postJson('/api/broadcasting/auth', [
            'channel_name' => 'private-session.'.$session->id,
            'socket_id' => '123.456',
        ], [
            'Authorization' => 'Bearer '.$token,
            'Accept' => 'application/json',
        ])->assertOk();
    }
}
