<?php

namespace Tests\Unit\Services\Geo;

use App\DTO\Geo\UpsertUserGeoData;
use App\Models\User;
use App\Models\UserGeo;
use App\Services\Geo\UserGeoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserGeoServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_upsert_fuzzes_and_activates(): void
    {
        $user = User::factory()->create();
        $service = app(UserGeoService::class);

        $result = $service->upsert(
            $user,
            new UpsertUserGeoData(lat: 35.6892, lng: 51.38901, accuracy: 25.4),
            'telegram',
        );

        $this->assertTrue($result['ok']);
        $this->assertTrue($result['geo']['has_geo']);
        $this->assertTrue($result['geo']['is_active']);
        $this->assertArrayNotHasKey('lat', $result['geo']);
        $this->assertArrayNotHasKey('lng', $result['geo']);

        $geo = UserGeo::query()->where('user_id', $user->id)->first();
        $this->assertNotNull($geo);
        $this->assertSame(35.689, $geo->lat);
        $this->assertSame(51.389, $geo->lng);
        $this->assertSame(25, $geo->accuracy_m);
        $this->assertSame('telegram', $geo->source);
        $this->assertNotEmpty($geo->geohash);
    }

    public function test_clear_nulls_coordinates(): void
    {
        $user = User::factory()->create();
        $service = app(UserGeoService::class);

        $service->upsert($user, new UpsertUserGeoData(35.6892, 51.3890), 'telegram');
        $result = $service->clear($user->fresh());

        $this->assertTrue($result['ok']);
        $this->assertFalse($result['geo']['has_geo']);
        $this->assertFalse($result['geo']['is_active']);

        $geo = UserGeo::query()->where('user_id', $user->id)->first();
        $this->assertNull($geo->lat);
        $this->assertNull($geo->lng);
        $this->assertNull($geo->geohash);
        $this->assertFalse($geo->is_active);
    }

    public function test_rate_limit_soft_skips_small_moves(): void
    {
        $user = User::factory()->create();
        $service = app(UserGeoService::class);

        $service->upsert($user, new UpsertUserGeoData(35.689, 51.389), 'telegram');
        $firstUpdatedAt = UserGeo::query()->where('user_id', $user->id)->value('updated_at');

        $result = $service->upsert(
            $user->fresh(),
            new UpsertUserGeoData(35.6891, 51.3891),
            'telegram',
        );

        $this->assertTrue($result['skipped'] ?? false);
        $this->assertEquals(
            (string) $firstUpdatedAt,
            (string) UserGeo::query()->where('user_id', $user->id)->value('updated_at'),
        );
    }

    public function test_stale_flag(): void
    {
        $user = User::factory()->create();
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
        $geo->refresh();

        $this->assertTrue(app(UserGeoService::class)->isStale($geo));
    }
}
