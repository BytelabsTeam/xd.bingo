<?php

namespace Tests\Unit\Likes;

use App\Services\Likes\LikesReceivedListCache;
use App\Services\Observability\ReadModelMetricsRecorder;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class LikesReceivedListCacheTest extends TestCase
{
    private LikesReceivedListCache $cache;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->cache = new LikesReceivedListCache(app(ReadModelMetricsRecorder::class));
    }

    public function test_put_get_round_trip(): void
    {
        $payload = [
            'items' => [['like_id' => 1]],
            'unlock_coins' => 7,
            'send_coins' => 3,
        ];

        $this->cache->put(42, $payload);

        $this->assertSame($payload, $this->cache->get(42));
    }

    public function test_get_returns_null_for_missing_or_invalid_payload(): void
    {
        $this->assertNull($this->cache->get(99));

        Cache::store(config('nahsenas.read_model_store', 'array'))
            ->put('likes:received:7', ['not' => 'valid'], 60);

        $this->assertNull($this->cache->get(7));
    }

    public function test_forget_and_forget_pair(): void
    {
        $payload = ['items' => [], 'unlock_coins' => 0, 'send_coins' => 0];
        $this->cache->put(1, $payload);
        $this->cache->put(2, $payload);

        $this->cache->forget(1);
        $this->assertNull($this->cache->get(1));
        $this->assertNotNull($this->cache->get(2));

        $this->cache->put(1, $payload);
        $this->cache->forgetPair(1, 2);
        $this->assertNull($this->cache->get(1));
        $this->assertNull($this->cache->get(2));
    }

    public function test_normalize_unwraps_legacy_data_envelope(): void
    {
        Cache::store(config('nahsenas.read_model_store', 'array'))
            ->put('likes:received:3', [
                'data' => [
                    'items' => [['like_id' => 9]],
                    'unlock_coins' => 1,
                    'send_coins' => 2,
                ],
            ], 60);

        $got = $this->cache->get(3);
        $this->assertNotNull($got);
        $this->assertSame(9, $got['items'][0]['like_id']);
    }
}
