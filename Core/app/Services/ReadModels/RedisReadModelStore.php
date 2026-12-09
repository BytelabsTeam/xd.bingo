<?php

namespace App\Services\ReadModels;

use App\Services\Observability\ReadModelMetricsRecorder;
use Illuminate\Support\Facades\Cache;

class RedisReadModelStore
{
    private const RECENT_SESSION_TTL_SECONDS = 604800;

    public function __construct(
        private readonly ReadModelMetricsRecorder $metrics,
    ) {}

    private function store()
    {
        return Cache::store(config('nahsenas.read_model_store', 'redis'));
    }

    public function getRecentSessionId(int $userId): ?int
    {
        return $this->metrics->get('active_session', function () use ($userId): ?int {
            $value = $this->store()->get($this->recentSessionKey($userId));

            return $value !== null ? (int) $value : null;
        });
    }

    public function setRecentSessionId(int $userId, int $sessionId): void
    {
        $this->metrics->put('active_session', function () use ($userId, $sessionId): void {
            $this->store()->put(
                $this->recentSessionKey($userId),
                $sessionId,
                self::RECENT_SESSION_TTL_SECONDS,
            );
        });
    }

    public function forgetRecentSessionId(int $userId): void
    {
        $this->metrics->forget('active_session', function () use ($userId): void {
            $this->store()->forget($this->recentSessionKey($userId));
        });
    }

    private function recentSessionKey(int $userId): string
    {
        return "user:{$userId}:recent_session";
    }
}
