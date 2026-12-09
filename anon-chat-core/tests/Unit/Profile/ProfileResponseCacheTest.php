<?php

namespace Tests\Unit\Profile;

use App\Models\User;
use App\Services\Profile\ProfileResponseCache;
use App\Services\Profile\ProfileService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class ProfileResponseCacheTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::store(config('nahsenas.read_model_store', 'redis'))->flush();
    }

    public function test_get_own_normalizes_legacy_object_nested_payload(): void
    {
        $user = User::factory()->create();

        Cache::store(config('nahsenas.read_model_store', 'redis'))->put(
            "profile:own:{$user->id}",
            [
                'id' => $user->id,
                'province' => (object) ['id' => 42, 'name' => 'Cached'],
            ],
        );

        $cached = app(ProfileResponseCache::class)->getOwn($user->id);

        $this->assertIsArray($cached);
        $this->assertSame(42, $cached['province']['id']);
        $this->assertSame('Cached', $cached['province']['name']);
    }

    public function test_get_payload_returns_plain_arrays_from_warm_cache(): void
    {
        $user = User::factory()->create();

        Cache::store(config('nahsenas.read_model_store', 'redis'))->put(
            "profile:own:{$user->id}",
            [
                'id' => $user->id,
                'display_name' => $user->display_name,
                'city' => (object) ['id' => 9, 'name' => 'City'],
            ],
        );

        $payload = app(ProfileService::class)->getPayload($user);

        $this->assertIsArray($payload['city']);
        $this->assertSame(9, $payload['city']['id']);
    }

    public function test_warm_own_write_through_keeps_forever_cache_fresh(): void
    {
        $user = User::factory()->create(['bio' => 'Before']);

        app(ProfileService::class)->warmOwn($user);
        $this->assertSame('Before', app(ProfileResponseCache::class)->getOwn($user->id)['bio'] ?? null);

        $user->update(['bio' => 'After']);
        app(ProfileService::class)->warmOwn($user->fresh());

        $this->assertSame('After', app(ProfileResponseCache::class)->getOwn($user->id)['bio'] ?? null);
    }

    public function test_forget_public_for_target_clears_viewer_specific_public_entries(): void
    {
        $target = User::factory()->create();
        $viewer = User::factory()->create();
        $cache = app(ProfileResponseCache::class);

        $cache->putPublic((int) $viewer->id, (int) $target->id, [
            'id' => $target->id,
            'bio' => 'Stale',
            'own_tags' => [],
        ]);
        $cache->putOwn((int) $target->id, [
            'id' => $target->id,
            'bio' => 'Own stale',
        ]);

        $this->assertNotNull($cache->getPublic((int) $viewer->id, (int) $target->id));
        $this->assertNotNull($cache->getOwn((int) $target->id));

        $cache->forgetPublicForTarget((int) $target->id);

        $this->assertNull($cache->getPublic((int) $viewer->id, (int) $target->id));
        $this->assertNull($cache->getOwn((int) $target->id));
    }
}
