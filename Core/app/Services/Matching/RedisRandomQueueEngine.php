<?php

namespace App\Services\Matching;

use App\Contracts\Matching\RandomQueueEngineInterface;
use App\Models\RandomMatchQueueEntry;
use App\Services\Observability\ReadModelMetricsRecorder;
use Illuminate\Support\Facades\Redis;

class RedisRandomQueueEngine implements RandomQueueEngineInterface
{
    private const QUEUE_KEY = 'random_queue:searching';

    public function __construct(
        private readonly ReadModelMetricsRecorder $metrics,
    ) {}

    public function enqueue(RandomMatchQueueEntry $entry): void
    {
        $this->metrics->put('random_queue', function () use ($entry): void {
            $this->connection()->hSet(
                $this->key(),
                (string) $entry->user_id,
                (string) $entry->joined_at->timestamp,
            );
        });
    }

    public function dequeue(int $userId): void
    {
        $this->metrics->put('random_queue', function () use ($userId): void {
            $this->connection()->hDel($this->key(), (string) $userId);
        });
    }

    private function connection()
    {
        return Redis::connection(config('cache.stores.redis.connection', 'cache'));
    }

    private function key(): string
    {
        return config('cache.prefix').self::QUEUE_KEY;
    }
}
