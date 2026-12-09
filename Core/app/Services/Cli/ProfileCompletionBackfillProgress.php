<?php

namespace App\Services\Cli;

use Illuminate\Support\Facades\Cache;

class ProfileCompletionBackfillProgress
{
    private const CACHE_TTL_SECONDS = 86400;

    public function start(string $operationId, int $total): void
    {
        Cache::put($this->cacheKey($operationId), [
            'total' => $total,
            'remaining' => $total,
            'succeeded' => 0,
            'failed' => 0,
            'failed_ids' => [],
            'events' => [],
        ], self::CACHE_TTL_SECONDS);
    }

    public function markFinished(string $operationId, int $userId, bool $ok): void
    {
        $this->withLock($operationId, function () use ($operationId, $userId, $ok): void {
            $key = $this->cacheKey($operationId);
            $state = Cache::get($key);
            if (! is_array($state)) {
                return;
            }

            if ($ok) {
                $state['succeeded'] = (int) ($state['succeeded'] ?? 0) + 1;
            } else {
                $state['failed'] = (int) ($state['failed'] ?? 0) + 1;
                $failedIds = is_array($state['failed_ids'] ?? null) ? $state['failed_ids'] : [];
                $failedIds[] = $userId;
                $state['failed_ids'] = array_values(array_unique(array_map('intval', $failedIds)));
            }

            $events = is_array($state['events'] ?? null) ? $state['events'] : [];
            $events[] = [
                'user_id' => $userId,
                'ok' => $ok,
            ];
            $state['events'] = $events;
            $state['remaining'] = max(0, (int) ($state['remaining'] ?? 0) - 1);

            Cache::put($key, $state, self::CACHE_TTL_SECONDS);
        });
    }

    /**
     * @return list<array{user_id: int, ok: bool}>
     */
    public function drainEvents(string $operationId): array
    {
        return $this->withLock($operationId, function () use ($operationId): array {
            $key = $this->cacheKey($operationId);
            $state = Cache::get($key);
            if (! is_array($state)) {
                return [];
            }

            $events = is_array($state['events'] ?? null) ? $state['events'] : [];
            $state['events'] = [];
            Cache::put($key, $state, self::CACHE_TTL_SECONDS);

            $drained = [];
            foreach ($events as $event) {
                if (! is_array($event)) {
                    continue;
                }

                $drained[] = [
                    'user_id' => (int) ($event['user_id'] ?? 0),
                    'ok' => (bool) ($event['ok'] ?? false),
                ];
            }

            return $drained;
        });
    }

    /**
     * @return array{total: int, remaining: int, succeeded: int, failed: int, failed_ids: list<int>}
     */
    public function snapshot(string $operationId): array
    {
        $state = Cache::get($this->cacheKey($operationId));
        if (! is_array($state)) {
            return [
                'total' => 0,
                'remaining' => 0,
                'succeeded' => 0,
                'failed' => 0,
                'failed_ids' => [],
            ];
        }

        $failedIds = is_array($state['failed_ids'] ?? null) ? $state['failed_ids'] : [];

        return [
            'total' => (int) ($state['total'] ?? 0),
            'remaining' => (int) ($state['remaining'] ?? 0),
            'succeeded' => (int) ($state['succeeded'] ?? 0),
            'failed' => (int) ($state['failed'] ?? 0),
            'failed_ids' => array_values(array_map('intval', $failedIds)),
        ];
    }

    public function forget(string $operationId): void
    {
        Cache::forget($this->cacheKey($operationId));
    }

    /**
     * @template T
     * @param  callable(): T  $callback
     * @return T
     */
    private function withLock(string $operationId, callable $callback): mixed
    {
        return Cache::lock($this->cacheKey($operationId).':lock', 10)->block(5, $callback);
    }

    private function cacheKey(string $operationId): string
    {
        return 'cli_profile_completion_backfill:'.$operationId;
    }
}
