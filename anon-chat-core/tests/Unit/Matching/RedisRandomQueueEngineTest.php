<?php

namespace Tests\Unit\Matching;

use App\Models\RandomMatchQueueEntry;
use App\Services\Matching\RedisRandomQueueEngine;
use Illuminate\Support\Facades\Redis;
use Mockery;
use Tests\TestCase;

class RedisRandomQueueEngineTest extends TestCase
{
    public function test_enqueue_and_dequeue_use_hash_operations(): void
    {
        $entry = new RandomMatchQueueEntry([
            'user_id' => 42,
            'joined_at' => now(),
        ]);

        $key = config('cache.prefix').'random_queue:searching';
        $connection = Mockery::mock();

        Redis::shouldReceive('connection')
            ->with('cache')
            ->andReturn($connection);

        $connection->shouldReceive('hSet')
            ->once()
            ->with($key, '42', (string) $entry->joined_at->timestamp);

        $connection->shouldReceive('hDel')
            ->once()
            ->with($key, '42');

        $engine = app(RedisRandomQueueEngine::class);

        $engine->enqueue($entry);
        $engine->dequeue(42);
    }
}
