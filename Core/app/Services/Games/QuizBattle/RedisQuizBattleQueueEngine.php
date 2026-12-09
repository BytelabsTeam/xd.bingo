<?php

namespace App\Services\Games\QuizBattle;

use App\Models\QuizBattleQueueEntry;
use App\Services\Observability\ReadModelMetricsRecorder;
use Illuminate\Support\Facades\Cache;

class RedisQuizBattleQueueEngine
{
    private const QUEUE_KEY = 'quiz_battle_queue:searching';

    public function __construct(
        private readonly ReadModelMetricsRecorder $metrics,
    ) {}

    public function enqueue(QuizBattleQueueEntry $entry): void
    {
        $this->metrics->put('quiz_battle_queue', function () use ($entry): void {
            $queue = $this->queue();
            $queue[(string) $entry->user_id] = json_encode([
                'joined_at' => $entry->joined_at->timestamp,
                'opponent_gender' => $entry->opponent_gender->value,
            ], JSON_THROW_ON_ERROR);
            $this->saveQueue($queue);
        });
    }

    public function dequeue(int $userId): void
    {
        $this->metrics->put('quiz_battle_queue', function () use ($userId): void {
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
