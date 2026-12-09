<?php

namespace App\Services\Games\TruthOrDare;

use App\Models\TruthOrDareQueueEntry;
use App\Services\Observability\ReadModelMetricsRecorder;
use Illuminate\Support\Facades\Cache;

class RedisTruthOrDareQueueEngine
{
    private const QUEUE_KEY = 'tod_queue:searching';

    public function __construct(
        private readonly ReadModelMetricsRecorder $metrics,
    ) {}

    public function enqueue(TruthOrDareQueueEntry $entry): void
    {
        $this->metrics->put('tod_queue', function () use ($entry): void {
            $queue = $this->queue();
            $queue[(string) $entry->user_id] = (string) $entry->joined_at->timestamp;
            $this->saveQueue($queue);
        });
    }

    public function dequeue(int $userId): void
    {
        $this->metrics->put('tod_queue', function () use ($userId): void {
            $queue = $this->queue();
            unset($queue[(string) $userId]);
            $this->saveQueue($queue);
        });
    }

    /** @return array<string, string> */
    private function queue(): array
    {
        $value = Cache::get($this->key(), []);

        return is_array($value) ? $value : [];
    }

    /** @param  array<string, string>  $queue */
    private function saveQueue(array $queue): void
    {
        Cache::put($this->key(), $queue, now()->addDay());
    }

    private function key(): string
    {
        return self::QUEUE_KEY;
    }
}
