<?php

namespace Tests\Feature\Discovery;

use App\Enums\ProductSettingKey;
use App\Models\Province;
use App\Services\Settings\ProductSettingsService;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\InteractsWithDiscoveryRanking;
use Tests\TestCase;

class DiscoveryFiltersAndExhaustedTest extends TestCase
{
    use InteractsWithDiscoveryRanking;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
        Cache::store(config('nahsenas.read_model_store', 'array'))->flush();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_age_filter_hard_matches_and_excludes_null_birth_date(): void
    {
        $viewer = $this->makeDiscoveryViewer();
        $inRange = $this->makeDiscoveryCandidate([
            'birth_date' => now()->subYears(25)->toDateString(),
            'last_active_at' => now(),
        ]);
        $tooYoung = $this->makeDiscoveryCandidate([
            'birth_date' => now()->subYears(18)->toDateString(),
            'last_active_at' => now()->subMinute(),
        ]);
        $noBirth = $this->makeDiscoveryCandidate([
            'birth_date' => null,
            'last_active_at' => now()->subMinutes(2),
        ]);

        Sanctum::actingAs($viewer);

        $ids = collect($this->getJson('/api/discovery/list?page=1&age_min=22&age_max=30')
            ->assertOk()
            ->assertJsonPath('exhausted', false)
            ->json('items'))
            ->pluck('id')
            ->all();

        $this->assertContains($inRange->id, $ids);
        $this->assertNotContains($tooYoung->id, $ids);
        $this->assertNotContains($noBirth->id, $ids);
    }

    public function test_province_filter_hard_matches(): void
    {
        $tehran = Province::query()->create(['name' => 'Tehran', 'slug' => 'tehran-f', 'sort_order' => 1]);
        $isfahan = Province::query()->create(['name' => 'Isfahan', 'slug' => 'isfahan-f', 'sort_order' => 2]);

        $viewer = $this->makeDiscoveryViewer(['province_id' => $tehran->id]);
        $local = $this->makeDiscoveryCandidate([
            'province_id' => $tehran->id,
            'last_active_at' => now(),
        ]);
        $remote = $this->makeDiscoveryCandidate([
            'province_id' => $isfahan->id,
            'last_active_at' => now()->subMinute(),
        ]);

        Sanctum::actingAs($viewer);

        $ids = collect($this->getJson('/api/discovery/list?page=1&province_id='.$tehran->id)
            ->assertOk()
            ->json('items'))
            ->pluck('id')
            ->all();

        $this->assertContains($local->id, $ids);
        $this->assertNotContains($remote->id, $ids);
    }

    public function test_filtered_mode_excludes_members_without_gallery_photo(): void
    {
        $viewer = $this->makeDiscoveryViewer();
        $withPhoto = $this->makeDiscoveryCandidate([
            'birth_date' => now()->subYears(30)->toDateString(),
            'last_active_at' => now(),
        ], withGalleryPhoto: true);
        $withoutPhoto = $this->makeDiscoveryCandidate([
            'birth_date' => now()->subYears(28)->toDateString(),
            'last_active_at' => now()->subMinute(),
        ], withGalleryPhoto: false);

        Sanctum::actingAs($viewer);

        $ids = collect($this->getJson('/api/discovery/list?page=1&age_min=20&age_max=40')
            ->assertOk()
            ->json('items'))
            ->pluck('id')
            ->all();

        $this->assertContains($withPhoto->id, $ids);
        $this->assertNotContains($withoutPhoto->id, $ids);
    }

    public function test_unfiltered_excludes_members_without_gallery_photo(): void
    {
        $viewer = $this->makeDiscoveryViewer();
        $withoutPhoto = $this->makeDiscoveryCandidate([
            'last_active_at' => now(),
        ], withGalleryPhoto: false);

        Sanctum::actingAs($viewer);

        $ids = collect($this->getJson('/api/discovery/list?page=1')
            ->assertOk()
            ->json('items'))
            ->pluck('id')
            ->all();

        $this->assertNotContains($withoutPhoto->id, $ids);
    }

    public function test_put_filters_persists_and_list_uses_stored(): void
    {
        $province = Province::query()->create(['name' => 'Fars', 'slug' => 'fars-f', 'sort_order' => 1]);
        $viewer = $this->makeDiscoveryViewer();
        $match = $this->makeDiscoveryCandidate([
            'province_id' => $province->id,
            'birth_date' => now()->subYears(26)->toDateString(),
            'last_active_at' => now(),
        ]);
        $other = $this->makeDiscoveryCandidate([
            'birth_date' => now()->subYears(40)->toDateString(),
            'last_active_at' => now()->subMinute(),
        ]);

        Sanctum::actingAs($viewer);

        $this->putJson('/api/discovery/filters', [
            'age_min' => 22,
            'age_max' => 30,
            'province_id' => $province->id,
        ])
            ->assertOk()
            ->assertJsonPath('filters.age_min', 22)
            ->assertJsonPath('filters.province_id', $province->id);

        $this->getJson('/api/discovery/meta')
            ->assertOk()
            ->assertJsonPath('filters.age_min', 22)
            ->assertJsonPath('filters.province_id', $province->id);

        $ids = collect($this->getJson('/api/discovery/list?page=1')->assertOk()->json('items'))
            ->pluck('id')
            ->all();

        $this->assertContains($match->id, $ids);
        $this->assertNotContains($other->id, $ids);

        $viewer->refresh();
        $this->assertSame(22, $viewer->member_preferences['discovery_filters']['age_min'] ?? null);
    }

    public function test_query_filters_override_stored_for_request(): void
    {
        $tehran = Province::query()->create(['name' => 'Tehran', 'slug' => 'tehran-o', 'sort_order' => 1]);
        $isfahan = Province::query()->create(['name' => 'Isfahan', 'slug' => 'isfahan-o', 'sort_order' => 2]);

        $viewer = $this->makeDiscoveryViewer();
        $viewer->update([
            'member_preferences' => [
                'discovery_filters' => [
                    'age_min' => null,
                    'age_max' => null,
                    'province_id' => $tehran->id,
                ],
            ],
        ]);

        $inIsfahan = $this->makeDiscoveryCandidate([
            'province_id' => $isfahan->id,
            'last_active_at' => now(),
        ]);
        $inTehran = $this->makeDiscoveryCandidate([
            'province_id' => $tehran->id,
            'last_active_at' => now()->subMinute(),
        ]);

        Sanctum::actingAs($viewer);

        $ids = collect($this->getJson('/api/discovery/list?page=1&province_id='.$isfahan->id)
            ->assertOk()
            ->assertJsonPath('filters.province_id', $isfahan->id)
            ->json('items'))
            ->pluck('id')
            ->all();

        $this->assertContains($inIsfahan->id, $ids);
        $this->assertNotContains($inTehran->id, $ids);

        $viewer->refresh();
        $this->assertSame(
            $tehran->id,
            $viewer->member_preferences['discovery_filters']['province_id'] ?? null,
        );
    }

    public function test_exhausted_returns_empty_even_with_new_filters(): void
    {
        $viewer = $this->makeDiscoveryViewer();
        $this->makeDiscoveryCandidate(['last_active_at' => now()]);

        Sanctum::actingAs($viewer);

        $this->getJson('/api/discovery/list?page=1')
            ->assertOk()
            ->assertJsonPath('exhausted', false)
            ->assertJsonCount(1, 'items');

        $this->postJson('/api/discovery/exhausted')
            ->assertOk()
            ->assertJsonPath('exhausted', true);

        $this->getJson('/api/discovery/list?page=1')
            ->assertOk()
            ->assertJsonPath('exhausted', true)
            ->assertJsonCount(0, 'items');

        $this->getJson('/api/discovery/list?page=1&age_min=20&age_max=40')
            ->assertOk()
            ->assertJsonPath('exhausted', true)
            ->assertJsonCount(0, 'items');

        $this->getJson('/api/discovery/meta')
            ->assertOk()
            ->assertJsonPath('exhausted', true)
            ->assertJsonPath('max_unlocked_page', 0);
    }

    public function test_exhausted_is_idempotent_and_clears_after_cooldown(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-22 12:00:00'));
        app(ProductSettingsService::class)->setMany([
            ProductSettingKey::DiscoveryExhaustedCooldownMinutes->value => 2,
        ]);
        $viewer = $this->makeDiscoveryViewer();
        $this->makeDiscoveryCandidate(['last_active_at' => now()]);

        Sanctum::actingAs($viewer);

        $this->postJson('/api/discovery/exhausted')->assertOk();
        $this->postJson('/api/discovery/exhausted')
            ->assertOk()
            ->assertJsonPath('exhausted', true);

        $this->getJson('/api/discovery/list?page=1')
            ->assertJsonCount(0, 'items');

        Carbon::setTestNow(Carbon::parse('2026-09-22 12:02:01'));

        $this->getJson('/api/discovery/list?page=1')
            ->assertOk()
            ->assertJsonPath('exhausted', false)
            ->assertJsonCount(1, 'items');
    }

    public function test_age_validation_requires_both_bounds_in_16_80(): void
    {
        $viewer = $this->makeDiscoveryViewer();
        Sanctum::actingAs($viewer);

        $this->getJson('/api/discovery/list?page=1&age_min=20')
            ->assertStatus(422);

        $this->putJson('/api/discovery/filters', ['age_min' => 16, 'age_max' => 90])
            ->assertStatus(422);

        $this->putJson('/api/discovery/filters', ['age_min' => 40, 'age_max' => 20])
            ->assertStatus(422);
    }

    public function test_paid_boost_only_when_matching_filters(): void
    {
        $tehran = Province::query()->create(['name' => 'Tehran', 'slug' => 'tehran-b', 'sort_order' => 1]);
        $isfahan = Province::query()->create(['name' => 'Isfahan', 'slug' => 'isfahan-b', 'sort_order' => 2]);

        $viewer = $this->makeDiscoveryViewer(['province_id' => $tehran->id]);
        $boostMatch = $this->makeDiscoveryCandidate([
            'province_id' => $tehran->id,
            'boost_expires_at' => now()->addHour(),
            'last_active_at' => now()->subHour(),
        ]);
        $boostMiss = $this->makeDiscoveryCandidate([
            'province_id' => $isfahan->id,
            'boost_expires_at' => now()->addHours(2),
            'last_active_at' => now()->subMinutes(30),
        ]);
        $organic = $this->makeDiscoveryCandidate([
            'province_id' => $tehran->id,
            'last_active_at' => now(),
        ]);

        Sanctum::actingAs($viewer);

        $items = $this->getJson('/api/discovery/list?page=1&province_id='.$tehran->id)
            ->assertOk()
            ->json('items');

        $ids = collect($items)->pluck('id')->all();
        $this->assertContains($boostMatch->id, $ids);
        $this->assertNotContains($boostMiss->id, $ids);
        $this->assertContains($organic->id, $ids);

        $boostCard = collect($items)->firstWhere('id', $boostMatch->id);
        $this->assertSame('PaidBoost', $boostCard['slot_type']);
    }

    public function test_clear_filters_restores_default_feed(): void
    {
        $viewer = $this->makeDiscoveryViewer();
        $viewer->update([
            'member_preferences' => [
                'discovery_filters' => ['age_min' => 20, 'age_max' => 25, 'province_id' => null],
            ],
        ]);

        Sanctum::actingAs($viewer);

        $this->putJson('/api/discovery/filters', [
            'age_min' => null,
            'age_max' => null,
            'province_id' => null,
        ])
            ->assertOk()
            ->assertJsonPath('filters', null);

        $viewer->refresh();
        $this->assertArrayNotHasKey('discovery_filters', $viewer->member_preferences ?? []);
    }

    public function test_different_filter_fingerprints_build_separate_feeds(): void
    {
        $tehran = Province::query()->create(['name' => 'Tehran', 'slug' => 'tehran-c', 'sort_order' => 1]);
        $isfahan = Province::query()->create(['name' => 'Isfahan', 'slug' => 'isfahan-c', 'sort_order' => 2]);

        $viewer = $this->makeDiscoveryViewer();
        $a = $this->makeDiscoveryCandidate(['province_id' => $tehran->id, 'last_active_at' => now()]);
        $b = $this->makeDiscoveryCandidate(['province_id' => $isfahan->id, 'last_active_at' => now()]);

        Sanctum::actingAs($viewer);

        $first = collect($this->getJson('/api/discovery/list?page=1&province_id='.$tehran->id)
            ->assertOk()
            ->json('items'))
            ->pluck('id')
            ->all();
        $second = collect($this->getJson('/api/discovery/list?page=1&province_id='.$isfahan->id)
            ->assertOk()
            ->json('items'))
            ->pluck('id')
            ->all();

        $this->assertContains($a->id, $first);
        $this->assertNotContains($b->id, $first);
        $this->assertContains($b->id, $second);
        $this->assertNotContains($a->id, $second);
    }
}
