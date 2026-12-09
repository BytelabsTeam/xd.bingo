<?php

namespace Tests\Feature\Geo;

use App\Enums\AccountStatus;
use App\Models\User;
use App\Models\UserGeo;
use App\Models\UserPlatform;
use App\Enums\Platform;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class UserGeoApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_put_geo_me_upserts_and_hides_coordinates(): void
    {
        $user = $this->makeTelegramUser();
        Sanctum::actingAs($user);

        $response = $this->withHeader('X-Platform', 'telegram')
            ->putJson('/api/geo/me', [
                'lat' => 35.6892,
                'lng' => 51.3890,
                'accuracy' => 25,
                'recorded_at' => '2026-04-11T16:00:00.000Z',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('geo.has_geo', true)
            ->assertJsonPath('geo.is_active', true)
            ->assertJsonPath('geo.source', 'telegram')
            ->assertJsonMissingPath('geo.lat')
            ->assertJsonMissingPath('geo.lng');

        $this->assertDatabaseHas('user_geos', [
            'user_id' => $user->id,
            'is_active' => true,
            'source' => 'telegram',
        ]);

        $geo = UserGeo::query()->where('user_id', $user->id)->first();
        $this->assertSame(35.689, $geo->lat);
        $this->assertSame(51.389, $geo->lng);
        $this->assertNotEmpty($geo->geohash);

        $this->assertArrayNotHasKey('lat', $response->json('geo'));
    }

    public function test_put_geo_me_validates_ranges(): void
    {
        $user = $this->makeTelegramUser();
        Sanctum::actingAs($user);

        $this->withHeader('X-Platform', 'telegram')
            ->putJson('/api/geo/me', [
                'lat' => 120,
                'lng' => 51.3890,
            ])
            ->assertStatus(422);
    }

    public function test_get_geo_me_status(): void
    {
        $user = $this->makeTelegramUser();
        Sanctum::actingAs($user);

        $this->withHeader('X-Platform', 'telegram')
            ->getJson('/api/geo/me')
            ->assertOk()
            ->assertJsonPath('geo.has_geo', false)
            ->assertJsonPath('geo.is_active', false);

        $this->withHeader('X-Platform', 'telegram')
            ->putJson('/api/geo/me', ['lat' => 35.6892, 'lng' => 51.3890])
            ->assertOk();

        $this->withHeader('X-Platform', 'telegram')
            ->getJson('/api/geo/me')
            ->assertOk()
            ->assertJsonPath('geo.has_geo', true)
            ->assertJsonPath('geo.stale', false)
            ->assertJsonMissingPath('geo.lat');
    }

    public function test_delete_geo_me_clears(): void
    {
        $user = $this->makeTelegramUser();
        Sanctum::actingAs($user);

        $this->withHeader('X-Platform', 'telegram')
            ->putJson('/api/geo/me', ['lat' => 35.6892, 'lng' => 51.3890])
            ->assertOk();

        $this->withHeader('X-Platform', 'telegram')
            ->deleteJson('/api/geo/me')
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('geo.has_geo', false)
            ->assertJsonPath('geo.is_active', false);

        $geo = UserGeo::query()->where('user_id', $user->id)->first();
        $this->assertNull($geo->lat);
        $this->assertFalse($geo->is_active);
    }

    public function test_rate_limit_soft_skip_within_window(): void
    {
        $user = $this->makeTelegramUser();
        Sanctum::actingAs($user);

        $this->withHeader('X-Platform', 'telegram')
            ->putJson('/api/geo/me', ['lat' => 35.689, 'lng' => 51.389])
            ->assertOk()
            ->assertJsonMissingPath('skipped');

        $this->withHeader('X-Platform', 'telegram')
            ->putJson('/api/geo/me', ['lat' => 35.6891, 'lng' => 51.3891])
            ->assertOk()
            ->assertJsonPath('skipped', true)
            ->assertJsonPath('geo.has_geo', true);
    }

    public function test_meaningful_move_bypasses_rate_limit(): void
    {
        $user = $this->makeTelegramUser();
        Sanctum::actingAs($user);

        $this->withHeader('X-Platform', 'telegram')
            ->putJson('/api/geo/me', ['lat' => 35.689, 'lng' => 51.389])
            ->assertOk();

        $this->withHeader('X-Platform', 'telegram')
            ->putJson('/api/geo/me', ['lat' => 35.720, 'lng' => 51.389])
            ->assertOk()
            ->assertJsonMissingPath('skipped');

        $geo = UserGeo::query()->where('user_id', $user->id)->first();
        $this->assertSame(35.72, $geo->lat);
    }

    public function test_get_reports_stale_when_updated_at_old(): void
    {
        $user = $this->makeTelegramUser();
        $geo = UserGeo::query()->create([
            'user_id' => $user->id,
            'lat' => 35.689,
            'lng' => 51.389,
            'geohash' => 'tnke12',
            'is_active' => true,
            'source' => 'telegram',
        ]);
        UserGeo::query()->whereKey($geo->id)->update([
            'created_at' => now()->subDays(10),
            'updated_at' => now()->subDays(10),
        ]);

        Sanctum::actingAs($user);

        $this->withHeader('X-Platform', 'telegram')
            ->getJson('/api/geo/me')
            ->assertOk()
            ->assertJsonPath('geo.has_geo', true)
            ->assertJsonPath('geo.stale', true);
    }

    private function makeTelegramUser(): User
    {
        $user = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'active_platform' => Platform::Telegram,
        ]);

        UserPlatform::query()->create([
            'user_id' => $user->id,
            'platform' => Platform::Telegram,
            'external_user_id' => (string) $user->id,
            'linked_at' => now(),
            'last_seen_at' => now(),
        ]);

        return $user;
    }
}
