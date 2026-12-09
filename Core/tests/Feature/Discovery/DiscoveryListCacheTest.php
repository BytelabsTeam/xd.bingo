<?php

namespace Tests\Feature\Discovery;

use App\Enums\ProductSettingKey;
use App\Services\Discovery\DiscoveryListCache;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\InteractsWithDiscoveryRanking;
use Tests\TestCase;

class DiscoveryListCacheTest extends TestCase
{
    use InteractsWithDiscoveryRanking;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
        Cache::store(config('nahsenas.read_model_store', 'redis'))->flush();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_stale_rendered_cache_with_mismatched_period_id_is_rebuilt(): void
    {
        $viewer = $this->makeDiscoveryViewer();
        $realMember = $this->makeDiscoveryCandidate(['display_name' => 'Real Member']);

        Sanctum::actingAs($viewer);

        $cache = app(DiscoveryListCache::class);
        $cache->putRenderedPage($viewer->id, 1, [
            'page' => 1,
            'page_size' => 20,
            'items' => [[
                'id' => 999_999,
                'display_name' => 'Ghost From Stale Cache',
                'slot_type' => 'organic',
                'is_active_now' => false,
                'photos' => [],
            ]],
            'has_more' => false,
            'charged' => true,
            'period_id' => 'stale-period-bucket',
            'expires_at' => null,
        ]);

        $response = $this->getJson('/api/discovery/list?page=1')->assertOk();
        $ids = collect($response->json('items'))->pluck('id')->all();

        $this->assertNotSame('stale-period-bucket', $response->json('period_id'));
        $this->assertNotContains(999_999, $ids);
        $this->assertContains($realMember->id, $ids);
        $this->assertFalse($response->json('charged'));
    }

    public function test_later_pages_stay_free_on_frozen_feed(): void
    {
        app(\App\Services\Settings\ProductSettingsService::class)->setMany([
            ProductSettingKey::DiscoveryPageSize->value => 10,
        ]);

        $viewer = $this->makeDiscoveryViewer();
        for ($i = 0; $i < 25; $i++) {
            $this->makeDiscoveryCandidate(['last_active_at' => now()->subMinutes($i)]);
        }

        Sanctum::actingAs($viewer);

        $this->getJson('/api/discovery/list?page=1')->assertOk();
        $this->getJson('/api/discovery/list?page=2')->assertOk()->assertJsonPath('charged', false);

        $this->getJson('/api/discovery/meta')
            ->assertOk()
            ->assertJsonPath('next_page_coins', 0)
            ->assertJsonPath('refresh_in_seconds', 0);

        Carbon::setTestNow(now()->addHours(3));

        $this->getJson('/api/discovery/list?page=2')->assertOk()->assertJsonPath('charged', false);
    }

    public function test_page_one_reload_still_filters_newly_blocked_member(): void
    {
        $viewer = $this->makeDiscoveryViewer();
        $blocked = $this->makeDiscoveryCandidate(['display_name' => 'Blocked Soon']);
        $this->makeDiscoveryCandidate(['display_name' => 'Other A']);
        $this->makeDiscoveryCandidate(['display_name' => 'Other B']);

        Sanctum::actingAs($viewer);

        $first = $this->getJson('/api/discovery/list?page=1')->assertOk();
        $this->assertContains($blocked->id, collect($first->json('items'))->pluck('id')->all());

        // Page 1 is live (PaidBoost overlay) and is not stored in the rendered-page cache.
        $cache = app(DiscoveryListCache::class);
        $this->assertNull($cache->getRenderedPage($viewer->id, 1));

        $this->postJson('/api/safety/blocks', [
            'blocked_user_id' => $blocked->id,
        ])->assertCreated();

        $reload = $this->getJson('/api/discovery/list?page=1')->assertOk();
        $reloadIds = collect($reload->json('items'))->pluck('id')->all();

        $this->assertNotContains($blocked->id, $reloadIds);
        $this->assertFalse($reload->json('charged'));
    }

    public function test_rendered_cache_hit_does_not_charge_on_reload(): void
    {
        app(\App\Services\Settings\ProductSettingsService::class)->setMany([
            ProductSettingKey::DiscoveryPageSize->value => 10,
        ]);

        $viewer = $this->makeDiscoveryViewer();
        for ($i = 0; $i < 25; $i++) {
            $this->makeDiscoveryCandidate(['last_active_at' => now()->subMinutes($i)]);
        }

        Sanctum::actingAs($viewer);

        $this->getJson('/api/discovery/list?page=1')->assertOk();
        $this->getJson('/api/discovery/list?page=2')->assertOk()->assertJsonPath('charged', false);
        $this->getJson('/api/discovery/list?page=2')
            ->assertOk()
            ->assertJsonPath('charged', false);
    }

    public function test_meta_refresh_in_seconds_is_zero_until_exhausted(): void
    {
        $viewer = $this->makeDiscoveryViewer();
        Sanctum::actingAs($viewer);

        $this->getJson('/api/discovery/meta')
            ->assertOk()
            ->assertJsonPath('refresh_in_seconds', 0)
            ->assertJsonPath('expires_at', null)
            ->assertJsonPath('exhausted', false);
    }
}
