<?php

namespace Tests\Feature\Integration;

use App\Enums\AccountStatus;
use App\Enums\Platform;
use App\Models\User;
use App\Models\UserPlatform;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\IntegrationTestHelpers;
use Tests\TestCase;

class IntegrationAuthFailureTest extends TestCase
{
    use IntegrationTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
    }

    public function test_me_without_authorization_returns_unauthorized(): void
    {
        $this->getJson('/api/account/me')->assertUnauthorized();
    }

    public function test_me_without_acting_user_header_returns_unauthorized(): void
    {
        $this->getJson('/api/account/me', [
            'Authorization' => 'Bearer '.self::BALE_SECRET,
        ])->assertUnauthorized();
    }

    public function test_platform_sync_without_bearer_returns_unauthorized(): void
    {
        $this->putJson('/api/account/platform-sync', [
            'external_user_id' => 'bale-no-auth',
        ])->assertUnauthorized();
    }

    public function test_platform_sync_with_invalid_secret_returns_unauthorized(): void
    {
        $this->putJson('/api/account/platform-sync', [
            'external_user_id' => 'bale-bad-secret',
        ], [
            'Authorization' => 'Bearer not-a-real-secret',
        ])->assertUnauthorized();
    }

    public function test_suspended_account_returns_forbidden(): void
    {
        $user = User::factory()->create([
            'account_status' => AccountStatus::Suspended,
        ]);
        UserPlatform::query()->create([
            'user_id' => $user->id,
            'platform' => Platform::Bale,
            'external_user_id' => 'bale-suspended',
            'linked_at' => now(),
            'last_seen_at' => now(),
        ]);

        $this->getJson('/api/account/me', $this->baleHeaders('bale-suspended'))
            ->assertForbidden()
            ->assertJsonPath('account_status', AccountStatus::Suspended->value);
    }

    public function test_platform_secret_is_not_treated_as_sanctum_token(): void
    {
        $this->getJson('/api/plans/me', [
            'Authorization' => 'Bearer '.self::BALE_SECRET,
        ])->assertUnauthorized();
    }

    public function test_platform_sync_without_external_user_id_returns_validation_error(): void
    {
        $this->putJson('/api/account/platform-sync', [
            'member_sync' => ['metadata' => ['locale' => 'fa']],
        ], [
            'Authorization' => 'Bearer '.self::BALE_SECRET,
        ])->assertUnprocessable();
    }

    public function test_platform_sync_rejects_future_birth_date_in_snapshot(): void
    {
        $this->putJson('/api/account/platform-sync', [
            'external_user_id' => 'bale-bad-birth',
            'member_sync' => [
                'profile_snapshot' => ['birth_date' => now()->addDay()->toDateString()],
            ],
        ], [
            'Authorization' => 'Bearer '.self::BALE_SECRET,
        ])->assertUnprocessable();
    }

    public function test_acting_user_id_without_platform_link_fails(): void
    {
        $user = User::factory()->create();

        $this->getJson('/api/account/me', $this->integrationHeaders(
            self::BALE_SECRET,
            'unused-external',
            (string) $user->id,
        ))->assertServerError();
    }

    public function test_sanctum_user_can_still_access_protected_routes(): void
    {
        $user = User::factory()->withWallet()->create();

        Sanctum::actingAs($user);

        $this->getJson('/api/account/me')
            ->assertOk()
            ->assertJsonPath('id', $user->id);
    }

    public function test_telegram_secret_registers_separate_user_from_bale(): void
    {
        $this->getJson('/api/account/me', $this->baleHeaders('shared-ext-1'))->assertOk();
        $baleId = UserPlatform::query()
            ->where('external_user_id', 'shared-ext-1')
            ->where('platform', Platform::Bale)
            ->value('user_id');

        $this->getJson('/api/account/me', $this->telegramHeaders('shared-ext-1'))->assertOk();
        $telegramId = UserPlatform::query()
            ->where('external_user_id', 'shared-ext-1')
            ->where('platform', Platform::Telegram)
            ->value('user_id');

        $this->assertNotSame($baleId, $telegramId);
    }
}
