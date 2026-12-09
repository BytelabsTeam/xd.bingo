<?php

namespace Tests\Feature\Discovery;

use App\Enums\ProductSettingKey;
use App\Models\MemberProfileView;
use App\Services\Settings\ProductSettingsService;
use App\Support\ApiErrorCode;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\InteractsWithDiscoveryRanking;
use Tests\TestCase;

class DiscoverySeenAndCooldownTest extends TestCase
{
    use InteractsWithDiscoveryRanking;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
        Cache::store(config('nahsenas.read_model_store', 'array'))->flush();
        app(ProductSettingsService::class)->setMany([
            ProductSettingKey::DiscoveryExhaustedCooldownMinutes->value => 2,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_seen_records_impression_and_does_not_write_profile_view(): void
    {
        $viewer = $this->makeDiscoveryViewer();
        $candidate = $this->makeDiscoveryCandidate(['last_active_at' => now()]);

        Sanctum::actingAs($viewer);

        $this->postJson('/api/discovery/seen', ['user_id' => $candidate->id])
            ->assertOk()
            ->assertJsonPath('seen', true)
            ->assertJsonPath('user_id', $candidate->id);

        $this->assertDatabaseHas('discovery_impressions', [
            'viewer_user_id' => $viewer->id,
            'candidate_user_id' => $candidate->id,
        ]);
        $this->assertSame(0, MemberProfileView::query()->count());
    }

    public function test_cannot_mark_self_seen(): void
    {
        $viewer = $this->makeDiscoveryViewer();
        Sanctum::actingAs($viewer);

        $this->postJson('/api/discovery/seen', ['user_id' => $viewer->id])
            ->assertStatus(422)
            ->assertJsonPath('code', ApiErrorCode::DiscoveryCannotSeenSelf->value);
    }

    public function test_seen_does_not_mutate_current_frozen_feed(): void
    {
        $viewer = $this->makeDiscoveryViewer();
        $candidate = $this->makeDiscoveryCandidate(['last_active_at' => now()]);

        Sanctum::actingAs($viewer);

        $first = collect($this->getJson('/api/discovery/list?page=1')->assertOk()->json('items'))
            ->pluck('id')
            ->all();
        $this->assertContains($candidate->id, $first);

        $this->postJson('/api/discovery/seen', ['user_id' => $candidate->id])->assertOk();

        $reload = collect($this->getJson('/api/discovery/list?page=1')->assertOk()->json('items'))
            ->pluck('id')
            ->all();
        $this->assertContains($candidate->id, $reload);
    }

    public function test_next_feed_after_cooldown_hard_excludes_seen_when_fresh_pool_exists(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-03 10:00:00', 'UTC'));

        $viewer = $this->makeDiscoveryViewer();
        $seen = $this->makeDiscoveryCandidate(['last_active_at' => now()]);
        Sanctum::actingAs($viewer);

        $this->getJson('/api/discovery/list?page=1')->assertOk();
        $this->postJson('/api/discovery/seen', ['user_id' => $seen->id])->assertOk();
        $this->postJson('/api/discovery/exhausted')->assertOk();

        $fresh = $this->makeDiscoveryCandidate(['last_active_at' => now()->subDay()]);

        Carbon::setTestNow(Carbon::parse('2026-10-03 10:03:00', 'UTC'));

        $ids = collect($this->getJson('/api/discovery/list?page=1')->assertOk()->json('items'))
            ->pluck('id')
            ->all();

        $this->assertContains($fresh->id, $ids);
        $this->assertNotContains($seen->id, $ids);
    }

    public function test_feed_stays_frozen_until_exhausted_even_after_wall_clock_advances(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-03 10:00:00', 'UTC'));

        $viewer = $this->makeDiscoveryViewer();
        $firstFace = $this->makeDiscoveryCandidate(['last_active_at' => now()]);
        Sanctum::actingAs($viewer);

        $first = collect($this->getJson('/api/discovery/list?page=1')->assertOk()->json('items'))
            ->pluck('id')
            ->all();
        $this->assertContains($firstFace->id, $first);
        $periodId = $this->getJson('/api/discovery/meta')->assertOk()->json('period_id');

        Carbon::setTestNow(Carbon::parse('2026-10-03 16:00:00', 'UTC'));
        $lateJoiner = $this->makeDiscoveryCandidate(['last_active_at' => now()]);

        $later = $this->getJson('/api/discovery/list?page=1')->assertOk();
        $this->assertSame($periodId, $later->json('period_id'));
        $this->assertContains($firstFace->id, collect($later->json('items'))->pluck('id')->all());
        $this->assertNotContains($lateJoiner->id, collect($later->json('items'))->pluck('id')->all());
        $this->assertSame(0, $this->getJson('/api/discovery/meta')->json('refresh_in_seconds'));
        $this->assertNull($this->getJson('/api/discovery/meta')->json('expires_at'));
    }

    public function test_exhausted_is_per_viewer_and_uses_setting_ttl(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-03 12:00:00', 'UTC'));

        $viewerA = $this->makeDiscoveryViewer();
        $viewerB = $this->makeDiscoveryViewer();
        $this->makeDiscoveryCandidate(['last_active_at' => now()]);

        Sanctum::actingAs($viewerA);
        $this->postJson('/api/discovery/exhausted')
            ->assertOk()
            ->assertJsonPath('exhausted', true);
        $this->getJson('/api/discovery/list?page=1')
            ->assertOk()
            ->assertJsonPath('exhausted', true)
            ->assertJsonCount(0, 'items');

        Sanctum::actingAs($viewerB);
        $this->getJson('/api/discovery/list?page=1')
            ->assertOk()
            ->assertJsonPath('exhausted', false)
            ->assertJsonCount(1, 'items');

        Sanctum::actingAs($viewerA);
        Carbon::setTestNow(Carbon::parse('2026-10-03 12:01:00', 'UTC'));
        $this->getJson('/api/discovery/list?page=1')
            ->assertJsonPath('exhausted', true);

        Carbon::setTestNow(Carbon::parse('2026-10-03 12:02:01', 'UTC'));
        $this->getJson('/api/discovery/list?page=1')
            ->assertOk()
            ->assertJsonPath('exhausted', false)
            ->assertJsonCount(1, 'items');
    }

    public function test_filters_during_exhausted_stay_locked(): void
    {
        $viewer = $this->makeDiscoveryViewer();
        $this->makeDiscoveryCandidate(['last_active_at' => now()]);
        Sanctum::actingAs($viewer);

        $this->postJson('/api/discovery/exhausted')->assertOk();

        $this->putJson('/api/discovery/filters', [
            'age_min' => 22,
            'age_max' => 30,
            'province_id' => null,
        ])->assertOk();

        $this->getJson('/api/discovery/list?page=1&age_min=22&age_max=30')
            ->assertOk()
            ->assertJsonPath('exhausted', true)
            ->assertJsonCount(0, 'items');
    }

    public function test_exhausted_is_idempotent_and_does_not_extend_ttl(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-03 12:00:00', 'UTC'));
        $viewer = $this->makeDiscoveryViewer();
        Sanctum::actingAs($viewer);

        $first = $this->postJson('/api/discovery/exhausted')->assertOk();
        $expires = $first->json('expires_at');

        Carbon::setTestNow(Carbon::parse('2026-10-03 12:00:30', 'UTC'));
        $second = $this->postJson('/api/discovery/exhausted')->assertOk();

        $this->assertSame($expires, $second->json('expires_at'));
        $this->assertSame($first->json('period_id'), $second->json('period_id'));
    }

    public function test_underfill_reuses_seen_when_no_unseen_eligible_remain(): void
    {
        $viewer = $this->makeDiscoveryViewer();
        $only = $this->makeDiscoveryCandidate(['last_active_at' => now()]);
        Sanctum::actingAs($viewer);

        $this->getJson('/api/discovery/list?page=1')->assertOk();
        $this->postJson('/api/discovery/seen', ['user_id' => $only->id])->assertOk();
        $this->postJson('/api/discovery/exhausted')->assertOk();

        Carbon::setTestNow(now()->addMinutes(3));

        $ids = collect($this->getJson('/api/discovery/list?page=1')->assertOk()->json('items'))
            ->pluck('id')
            ->all();

        $this->assertSame([$only->id], $ids);
    }
}
