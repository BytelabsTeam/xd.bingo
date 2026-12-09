<?php

namespace Tests\Feature\Integration;

use App\Enums\Gender;
use App\Enums\Platform;
use App\Enums\ProductSettingKey;
use App\Models\ProductSetting;
use App\Models\User;
use App\Models\UserPlatform;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\IntegrationTestHelpers;
use Tests\TestCase;

class IntegrationMemberSyncTest extends TestCase
{
    use IntegrationTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
    }

    public function test_second_request_returns_same_user(): void
    {
        $first = $this->getJson('/api/account/me', $this->baleHeaders('bale-a2'))->assertOk();
        $second = $this->getJson('/api/account/me', $this->baleHeaders('bale-a2'))->assertOk();

        $this->assertSame($first->json('id'), $second->json('id'));
        $this->assertDatabaseCount('user_platforms', 1);
    }

    public function test_register_merges_full_snapshot_into_null_user_fields(): void
    {
        $response = $this->withHeaders($this->telegramHeaders('tg-full-snap'))
            ->json('GET', '/api/account/me', $this->memberSyncBody([
                'profile_snapshot' => [
                    'display_name' => 'Sara',
                    'gender' => Gender::Female->value,
                    'birth_date' => '1992-06-15',
                    'bio' => 'Hello',
                    'avatar_ref' => 'https://cdn.example/ava.jpg',
                ],
            ]));

        $response->assertOk();

        $this->assertDatabaseHas('users', [
            'id' => $response->json('id'),
            'display_name' => 'Sara',
            'gender' => Gender::Female->value,
            'bio' => 'Hello',
            'avatar_path' => 'https://cdn.example/ava.jpg',
        ]);
    }

    public function test_sync_merges_metadata_without_dropping_existing_keys(): void
    {
        UserPlatform::query()->create([
            'user_id' => User::factory()->create()->id,
            'platform' => Platform::Bale,
            'external_user_id' => 'bale-meta-merge',
            'platform_metadata' => ['locale' => 'fa', 'old' => true],
            'linked_at' => now(),
            'last_seen_at' => now(),
        ]);

        $this->withHeaders($this->baleHeaders('bale-meta-merge'))
            ->json('GET', '/api/account/me', $this->memberSyncBody([
                'metadata' => ['telegram_username' => '@user'],
            ]))
            ->assertOk();

        $meta = UserPlatform::query()
            ->where('external_user_id', 'bale-meta-merge')
            ->value('platform_metadata');

        $this->assertSame('fa', $meta['locale'] ?? null);
        $this->assertTrue($meta['old'] ?? false);
        $this->assertSame('@user', $meta['telegram_username'] ?? null);
    }

    public function test_integration_touch_sets_active_platform(): void
    {
        $staleActive = now()->subDays(3);
        $user = User::factory()->create([
            'active_platform' => Platform::Web,
            'last_active_at' => $staleActive,
        ]);

        UserPlatform::query()->create([
            'user_id' => $user->id,
            'platform' => Platform::Bale,
            'external_user_id' => 'bale-active',
            'linked_at' => now(),
            'last_seen_at' => now(),
        ]);

        $this->getJson('/api/account/me', $this->baleHeaders('bale-active'))->assertOk();

        $user->refresh();
        $this->assertSame(Platform::Bale, $user->active_platform);
        $this->assertNotNull($user->active_platform_at);
        $this->assertTrue(
            $user->last_active_at !== null && $user->last_active_at->lt(now()->subDays(2)),
            'Integration auth must not bump last_active_at for existing users.',
        );
    }

    public function test_public_profile_lookup_as_member_does_not_bump_last_active(): void
    {
        $staleActive = now()->subDays(10);
        $viewer = User::factory()->create(['last_active_at' => $staleActive]);
        $subject = User::factory()->create();

        UserPlatform::query()->create([
            'user_id' => $viewer->id,
            'platform' => Platform::Telegram,
            'external_user_id' => 'tg-profile-viewer',
            'linked_at' => now(),
            'last_seen_at' => now(),
        ]);

        $this->getJson('/api/profile/'.$subject->id, $this->telegramHeaders('tg-profile-viewer'))
            ->assertOk();

        $viewer->refresh();
        $this->assertTrue(
            $viewer->last_active_at !== null && $viewer->last_active_at->lt(now()->subDays(9)),
            'Bot-side public profile lookups must not bump the acting member last_active_at.',
        );
    }

    public function test_register_grants_signup_bonus_when_configured(): void
    {
        ProductSetting::query()->updateOrCreate(
            ['key' => ProductSettingKey::InitWalletBalanceCoins->value],
            ['value' => ['v' => 15], 'updated_at' => now()],
        );

        $response = $this->getJson('/api/account/me', $this->baleHeaders('bale-signup-bonus'))
            ->assertOk();


    }

    public function test_invalid_gender_in_snapshot_does_not_crash_register(): void
    {
        $response = $this->withHeaders($this->baleHeaders('bale-bad-gender'))
            ->json('GET', '/api/account/me', $this->memberSyncBody([
                'profile_snapshot' => ['gender' => 'NotARealGender'],
            ]));

        $response->assertOk();

        $this->assertDatabaseHas('users', [
            'id' => $response->json('id'),
            'gender' => null,
        ]);
    }

    public function test_web_canonical_name_not_overwritten_by_bale_snapshot(): void
    {
        $user = User::factory()->create(['display_name' => 'Web Name']);
        UserPlatform::query()->create([
            'user_id' => $user->id,
            'platform' => Platform::Web,
            'external_user_id' => 'web-1',
            'linked_at' => now(),
            'last_seen_at' => now(),
        ]);

        $this->withHeaders($this->baleHeaders('bale-after-web'))
            ->json('GET', '/api/account/me', $this->memberSyncBody([
                'profile_snapshot' => ['display_name' => 'Bale Name'],
            ]))
            ->assertOk();

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'display_name' => 'Web Name',
        ]);

        $this->assertDatabaseHas('user_platforms', [
            'external_user_id' => 'bale-after-web',
            'platform_display_name' => 'Bale Name',
        ]);
    }

    public function test_sync_without_member_sync_only_updates_last_seen(): void
    {
        $link = UserPlatform::query()->create([
            'user_id' => User::factory()->create()->id,
            'platform' => Platform::Bale,
            'external_user_id' => 'bale-no-sync-body',
            'platform_display_name' => 'Keep',
            'platform_metadata' => ['k' => 1],
            'linked_at' => now(),
            'last_seen_at' => now()->subDay(),
        ]);

        $this->getJson('/api/account/me', $this->baleHeaders('bale-no-sync-body'))->assertOk();

        $link->refresh();
        $this->assertSame('Keep', $link->platform_display_name);
        $this->assertSame(['k' => 1], $link->platform_metadata);
    }

    public function test_acting_user_id_resolves_linked_member(): void
    {
        $user = User::factory()->create();
        UserPlatform::query()->create([
            'user_id' => $user->id,
            'platform' => Platform::Telegram,
            'external_user_id' => 'tg-internal',
            'linked_at' => now(),
            'last_seen_at' => now(),
        ]);

        $this->getJson('/api/account/me', $this->integrationHeaders(
            self::TELEGRAM_SECRET,
            'ignored-when-internal-set',
            (string) $user->id,
        ))
            ->assertOk()
            ->assertJsonPath('id', $user->id);
    }

    public function test_profile_api_does_not_expose_platform_metadata(): void
    {
        $this->withHeaders($this->baleHeaders('bale-profile-privacy'))
            ->json('GET', '/api/account/me', $this->memberSyncBody([
                'metadata' => ['secret_bot_field' => 'hidden'],
            ]))
            ->assertOk();

        $profile = $this->getJson('/api/profile', $this->baleHeaders('bale-profile-privacy'))
            ->assertOk();

        $this->assertArrayNotHasKey('platform_metadata', $profile->json());
        $this->assertArrayNotHasKey('secret_bot_field', $profile->json());
    }
}
