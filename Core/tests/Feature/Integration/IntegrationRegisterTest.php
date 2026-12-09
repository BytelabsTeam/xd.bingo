<?php

namespace Tests\Feature\Integration;

use App\Enums\Platform;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\IntegrationTestHelpers;
use Tests\TestCase;

class IntegrationRegisterTest extends TestCase
{
    use IntegrationTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
    }

    public function test_first_request_registers_user_with_nullable_profile(): void
    {
        $response = $this->getJson('/api/account/me', $this->baleHeaders('bale-999'));

        $response->assertOk();
        $this->assertGreaterThan(0, (int) $response->json('id'));

        $user = User::query()->find($response->json('id'));
        $this->assertNotNull($user);
        $this->assertNull($user->display_name);

        $this->assertDatabaseHas('user_platforms', [
            'platform' => Platform::Bale->value,
            'external_user_id' => 'bale-999',
        ]);
    }

    public function test_register_merges_snapshot_into_user_when_provided(): void
    {
        $response = $this->withHeaders($this->telegramHeaders('tg-1'))
            ->json('GET', '/api/account/me', $this->memberSyncBody([
                'profile_snapshot' => ['display_name' => 'Ali'],
                'metadata' => ['telegram_username' => '@ali'],
            ]));

        $response->assertOk();

        $this->assertDatabaseHas('users', [
            'id' => $response->json('id'),
            'display_name' => 'Ali',
        ]);

        $this->assertDatabaseHas('user_platforms', [
            'external_user_id' => 'tg-1',
            'platform_display_name' => 'Ali',
        ]);
    }

    public function test_invalid_secret_returns_unauthorized(): void
    {
        $this->getJson('/api/account/me', [
            'Authorization' => 'Bearer wrong-secret',
            'X-Acting-External-User-Id' => 'bale-1',
        ])->assertUnauthorized();
    }
}
