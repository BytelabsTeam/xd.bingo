<?php

namespace App\Services\Chat;

use App\Models\ChatSession;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;

/**
 * Redis SET of onboarded members with zero chat_sessions rows (any product_line/status).
 *
 * Membership ⇒ has_chat false (first-chat badge). Missing key ⇒ empty ⇒ all has_chat true.
 * Full rebuild daily at 05:00 Asia/Tehran (or artisan); mid-day chat does not SREM.
 *
 * When the app cache store is `array` (phpunit), membership is kept in that store so tests
 * do not require a live Redis.
 */
final class NeverChattedMembersStore
{
    public const KEY = 'chat:never_chatted';

    public const BUILDING_KEY = 'chat:never_chatted:building';

    private const TIMEZONE = 'Asia/Tehran';

    private const REBUILD_HOUR_MINUTE = '05:00';

    private const CHUNK_SIZE = 500;

    /** Sentinel so a successful empty rebuild still has EXISTS=true in Redis. */
    private const EMPTY_SENTINEL = '0';

    /**
     * @param  list<int>  $userIds
     * @return array<int, bool> userId => has_chat
     */
    public function forUserIds(array $userIds): array
    {
        $userIds = array_values(array_unique(array_map('intval', $userIds)));

        if ($userIds === []) {
            return [];
        }

        if (! $this->exists()) {
            return array_fill_keys($userIds, true);
        }

        if ($this->usesInMemory()) {
            $set = $this->memorySet();

            $result = [];
            foreach ($userIds as $userId) {
                $result[$userId] = ! isset($set[(string) $userId]);
            }

            return $result;
        }

        $result = [];
        $key = $this->prefixed(self::KEY);
        $flags = $this->connection()->pipeline(function ($pipe) use ($userIds, $key): void {
            foreach ($userIds as $userId) {
                $pipe->sismember($key, (string) $userId);
            }
        });

        foreach ($userIds as $index => $userId) {
            $inSet = (bool) ($flags[$index] ?? false);
            $result[$userId] = ! $inSet;
        }

        return $result;
    }

    public function exists(): bool
    {
        if ($this->usesInMemory()) {
            return Cache::has(self::KEY);
        }

        return (bool) $this->connection()->exists($this->prefixed(self::KEY));
    }

    public function remember(int $userId): void
    {
        if ($userId <= 0) {
            return;
        }

        if ($this->usesInMemory()) {
            $set = $this->memorySet();
            $set[(string) $userId] = true;
            Cache::forever(self::KEY, $set);

            return;
        }

        $this->connection()->sadd($this->prefixed(self::KEY), (string) $userId);
    }

    public function forget(int $userId): void
    {
        if ($userId <= 0) {
            return;
        }

        if ($this->usesInMemory()) {
            if (! Cache::has(self::KEY)) {
                return;
            }

            $set = $this->memorySet();
            unset($set[(string) $userId]);
            Cache::forever(self::KEY, $set);

            return;
        }

        $this->connection()->srem($this->prefixed(self::KEY), (string) $userId);
    }

    public function userHasAnyChatSession(int $userId): bool
    {
        return ChatSession::query()
            ->where(function (Builder $query) use ($userId): void {
                $query->where('member_one_id', $userId)
                    ->orWhere('member_two_id', $userId);
            })
            ->exists();
    }

    /**
     * Atomically replace the live SET with onboarded users who have no chat_sessions rows.
     *
     * @return int Number of user ids written into the SET
     */
    public function rebuild(): int
    {
        $ids = [];

        User::query()
            ->where('onboarding_completed', true)
            ->whereNotExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('chat_sessions')
                    ->where(function ($inner): void {
                        $inner->whereColumn('chat_sessions.member_one_id', 'users.id')
                            ->orWhereColumn('chat_sessions.member_two_id', 'users.id');
                    });
            })
            ->orderBy('id')
            ->chunkById(self::CHUNK_SIZE, function ($users) use (&$ids): void {
                foreach ($users as $user) {
                    $ids[] = (int) $user->id;
                }
            });

        $count = count($ids);

        if ($this->usesInMemory()) {
            $set = [];
            foreach ($ids as $id) {
                $set[(string) $id] = true;
            }
            Cache::forever(self::KEY, $set);

            return $count;
        }

        $connection = $this->connection();
        $building = $this->prefixed(self::BUILDING_KEY);
        $live = $this->prefixed(self::KEY);

        $connection->del($building);

        if ($count === 0) {
            $connection->sadd($building, self::EMPTY_SENTINEL);
        } else {
            foreach (array_chunk($ids, self::CHUNK_SIZE) as $chunk) {
                $connection->sadd($building, ...array_map('strval', $chunk));
            }
        }

        $connection->rename($building, $live);

        return $count;
    }

    public function shouldRunNow(?int $timestamp = null): bool
    {
        return $this->now($timestamp)->format('H:i') === self::REBUILD_HOUR_MINUTE;
    }

    public function coordinatorLockKey(?int $timestamp = null): string
    {
        return 'chat:never_chatted_rebuild:'.$this->now($timestamp)->toDateString();
    }

    public function tryAcquireCoordinatorLock(?int $timestamp = null): bool
    {
        return Cache::add($this->coordinatorLockKey($timestamp), true, now()->addMinutes(2));
    }

    public function runScheduledRebuild(?int $timestamp = null): ?int
    {
        if (! $this->shouldRunNow($timestamp)) {
            return null;
        }

        if (! $this->tryAcquireCoordinatorLock($timestamp)) {
            return null;
        }

        return $this->rebuild();
    }

    private function usesInMemory(): bool
    {
        return config('cache.default') === 'array';
    }

    /**
     * @return array<string, true>
     */
    private function memorySet(): array
    {
        $set = Cache::get(self::KEY, []);

        return is_array($set) ? $set : [];
    }

    private function connection()
    {
        return Redis::connection(config('cache.stores.redis.connection', 'cache'));
    }

    private function prefixed(string $key): string
    {
        return config('cache.prefix').$key;
    }

    private function now(?int $timestamp = null): CarbonImmutable
    {
        if ($timestamp !== null) {
            return CarbonImmutable::createFromTimestamp($timestamp, self::TIMEZONE);
        }

        return CarbonImmutable::now(self::TIMEZONE);
    }
}
