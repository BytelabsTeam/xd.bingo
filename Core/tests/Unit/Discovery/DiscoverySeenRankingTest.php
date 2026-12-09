<?php

namespace Tests\Unit\Discovery;

use App\Models\DiscoveryImpression;
use App\Services\Discovery\DiscoveryRankingEngine;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Concerns\InteractsWithDiscoveryRanking;
use Tests\TestCase;

class DiscoverySeenRankingTest extends TestCase
{
    use InteractsWithDiscoveryRanking;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
        Cache::store(config('nahsenas.read_model_store', 'array'))->flush();
    }

    public function test_seen_ids_are_hard_excluded_when_unseen_pool_fills_limit(): void
    {
        $viewer = $this->makeDiscoveryViewer();
        $seen = $this->makeDiscoveryCandidate(['last_active_at' => now()]);
        $freshA = $this->makeDiscoveryCandidate(['last_active_at' => now()->subDay()]);
        $freshB = $this->makeDiscoveryCandidate(['last_active_at' => now()->subDays(2)]);

        DiscoveryImpression::query()->create([
            'viewer_user_id' => $viewer->id,
            'candidate_user_id' => $seen->id,
            'created_at' => now(),
        ]);

        $ids = app(DiscoveryRankingEngine::class)
            ->rankedCandidates($viewer, [(int) $viewer->id], 2)
            ->pluck('id')
            ->all();

        $this->assertEqualsCanonicalizing([$freshA->id, $freshB->id], $ids);
        $this->assertNotContains($seen->id, $ids);
    }

    public function test_short_unseen_pool_does_not_underfill_from_seen(): void
    {
        $viewer = $this->makeDiscoveryViewer();
        $seen = $this->makeDiscoveryCandidate(['last_active_at' => now()]);
        $fresh = $this->makeDiscoveryCandidate(['last_active_at' => now()->subDay()]);

        DiscoveryImpression::query()->create([
            'viewer_user_id' => $viewer->id,
            'candidate_user_id' => $seen->id,
            'created_at' => now(),
        ]);

        $ids = app(DiscoveryRankingEngine::class)
            ->rankedCandidates($viewer, [(int) $viewer->id], 10)
            ->pluck('id')
            ->all();

        $this->assertSame([$fresh->id], $ids);
    }

    public function test_underfill_returns_least_recently_seen_when_unseen_pool_is_empty(): void
    {
        $viewer = $this->makeDiscoveryViewer();
        $olderSeen = $this->makeDiscoveryCandidate(['last_active_at' => now()]);
        $newerSeen = $this->makeDiscoveryCandidate(['last_active_at' => now()]);

        DiscoveryImpression::query()->insert([
            [
                'viewer_user_id' => $viewer->id,
                'candidate_user_id' => $olderSeen->id,
                'created_at' => now()->subDays(3),
            ],
            [
                'viewer_user_id' => $viewer->id,
                'candidate_user_id' => $newerSeen->id,
                'created_at' => now()->subHour(),
            ],
        ]);

        $ids = app(DiscoveryRankingEngine::class)
            ->rankedCandidates($viewer, [(int) $viewer->id], 2)
            ->pluck('id')
            ->all();

        $this->assertSame([$olderSeen->id, $newerSeen->id], $ids);
    }

    public function test_soft_demote_orders_fewer_impressions_first(): void
    {
        $viewer = $this->makeDiscoveryViewer();
        $other = $this->makeDiscoveryViewer();
        $heavy = $this->makeDiscoveryCandidate(['last_active_at' => now()]);
        $light = $this->makeDiscoveryCandidate(['last_active_at' => now()->subMinute()]);

        foreach (range(1, 8) as $i) {
            DiscoveryImpression::query()->create([
                'viewer_user_id' => $other->id,
                'candidate_user_id' => $heavy->id,
                'created_at' => now()->subMinutes($i),
            ]);
        }

        $ids = app(DiscoveryRankingEngine::class)
            ->rankedCandidates($viewer, [(int) $viewer->id], 2)
            ->pluck('id')
            ->all();

        $this->assertSame([$light->id, $heavy->id], $ids);
    }
}
