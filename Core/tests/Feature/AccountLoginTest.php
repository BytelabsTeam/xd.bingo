<?php

namespace Tests\Feature;

use App\Enums\Platform;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_web_login_in_local_creates_user_and_returns_token(): void
    {
        $response = $this->postJson('/api/account/login', [
            'platform' => Platform::Web->value,
            'external_user_id' => 'seed-web-1',
            'display_name' => 'Test User',
        ]);

        $response->assertOk()
            ->assertJsonStructure(['token', 'member' => ['id', 'referral_code']]);

        $this->assertDatabaseHas('user_platforms', [
            'platform' => Platform::Web->value,
            'external_user_id' => 'seed-web-1',
        ]);
    }

    public function test_bale_login_is_not_allowed_via_account_login(): void
    {
        $this->postJson('/api/account/login', [
            'platform' => Platform::Bale->value,
            'external_user_id' => 'bale-user-123',
        ])->assertStatus(422);
    }

    public function test_me_requires_authentication(): void
    {
        $this->getJson('/api/account/me')->assertUnauthorized();
    }

    public function test_integration_auth_can_access_me(): void
    {
        $this->getJson('/api/account/me', [
            'Authorization' => 'Bearer test-bale-secret',
            'X-Acting-External-User-Id' => 'bale-me-1',
        ])->assertOk();
    }
}
