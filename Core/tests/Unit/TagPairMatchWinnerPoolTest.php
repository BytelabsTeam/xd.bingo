<?php

namespace Tests\Unit;

use App\Models\User;
use App\Services\TagPairMatch\TagPairMatchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TagPairMatchWinnerPoolTest extends TestCase
{
    use RefreshDatabase;

    public function test_pick_winner_from_ranked_stays_within_top_pool(): void
    {
        $service = app(TagPairMatchService::class);

        $users = User::factory()->count(8)->create();
        $ranked = $users->values()->map(static fn (User $user, int $index): array => [
            'user' => $user,
            'score' => 100 - $index,
        ]);

        $topIds = $ranked
            ->take(TagPairMatchService::WINNER_POOL_SIZE)
            ->map(static fn (array $row): int => $row['user']->id)
            ->all();

        for ($i = 0; $i < 40; $i++) {
            $winner = $service->pickWinnerFromRanked($ranked);
            $this->assertContains($winner['user']->id, $topIds);
        }
    }

    public function test_pick_winner_works_when_fewer_than_pool_size(): void
    {
        $service = app(TagPairMatchService::class);
        $user = User::factory()->create();
        $ranked = collect([
            ['user' => $user, 'score' => 80],
        ]);

        $winner = $service->pickWinnerFromRanked($ranked);

        $this->assertSame($user->id, $winner['user']->id);
        $this->assertSame(80, $winner['score']);
    }
}
