<?php

namespace App\Services\Discovery;

use App\Services\Observability\ReadModelMetricsRecorder;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository;

class DiscoveryListCache
{
    public const FEED_TTL_SECONDS = 2_592_000;

    public function __construct(
        private readonly ReadModelMetricsRecorder $metrics,
    ) {}

    private function store(): Repository
    {
        return cache()->store(config('nahsenas.read_model_store', 'redis'));
    }

    /**
     * @return array{period_id: string, items: list<array{user_id: int, slot_type: string, is_active_now: bool}>}|null
     */
    public function getFeed(int $viewerId, string $filterHash = 'none'): ?array
    {
        return $this->metrics->get('discovery_feed', function () use ($viewerId, $filterHash): ?array {
            $value = $this->store()->get($this->feedKey($viewerId, $filterHash));
            if (! is_array($value) || ! isset($value['period_id'], $value['items']) || ! is_array($value['items'])) {
                return null;
            }

            return [
                'period_id' => (string) $value['period_id'],
                'items' => array_values($value['items']),
            ];
        });
    }

    /**
     * @param  list<array{user_id: int, slot_type: string, is_active_now: bool}>  $items
     */
    public function putFeed(
        int $viewerId,
        array $items,
        string $periodId,
        string $filterHash = 'none',
        int $ttlSeconds = self::FEED_TTL_SECONDS,
    ): void {
        $this->metrics->put('discovery_feed', function () use ($viewerId, $items, $periodId, $filterHash, $ttlSeconds): void {
            $ttl = max(1, $ttlSeconds);
            $this->store()->put($this->feedKey($viewerId, $filterHash), [
                'period_id' => $periodId,
                'items' => $items,
            ], $ttl);
            $this->rememberFeedHash($viewerId, $filterHash, $ttl);
        });
    }

    public function invalidateForViewer(int $viewerId): void
    {
        $hashes = $this->feedHashes($viewerId);
        if ($hashes === []) {
            $hashes = ['none'];
        }

        foreach ($hashes as $filterHash) {
            $this->store()->forget($this->feedKey($viewerId, $filterHash));

            for ($page = 1; $page <= 20; $page++) {
                $this->store()->forget($this->renderedPageKey($viewerId, $page, $filterHash));
            }
        }

        $this->store()->forget($this->hashIndexKey($viewerId));
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getRenderedPage(int $viewerId, int $page, string $filterHash = 'none'): ?array
    {
        $value = $this->store()->get($this->renderedPageKey($viewerId, $page, $filterHash));

        return is_array($value) ? $value : null;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function putRenderedPage(
        int $viewerId,
        int $page,
        array $payload,
        string $filterHash = 'none',
        int $ttlSeconds = self::FEED_TTL_SECONDS,
    ): void {
        $ttl = max(1, $ttlSeconds);
        $this->store()->put(
            $this->renderedPageKey($viewerId, $page, $filterHash),
            $payload,
            $ttl,
        );
        $this->rememberFeedHash($viewerId, $filterHash, $ttl);
    }

    public function forgetRenderedPage(int $viewerId, int $page, string $filterHash = 'none'): void
    {
        $this->store()->forget($this->renderedPageKey($viewerId, $page, $filterHash));
    }

    /**
     * @return array{period_id: string, expires_at: CarbonImmutable}|null
     */
    public function exhaustedState(int $viewerId): ?array
    {
        $value = $this->store()->get($this->exhaustedKey($viewerId));
        if (! is_array($value)) {
            return null;
        }

        $expiresAtTs = (int) ($value['expires_at'] ?? 0);
        if ($expiresAtTs <= now()->getTimestamp()) {
            $this->store()->forget($this->exhaustedKey($viewerId));

            return null;
        }

        return [
            'period_id' => (string) ($value['period_id'] ?? ''),
            'expires_at' => CarbonImmutable::createFromTimestampUTC($expiresAtTs),
        ];
    }

    public function isExhausted(int $viewerId): bool
    {
        return $this->exhaustedState($viewerId) !== null;
    }

    public function markExhausted(int $viewerId, string $periodId, int $ttlSeconds): void
    {
        if ($this->exhaustedState($viewerId) !== null) {
            return;
        }

        $ttl = max(1, $ttlSeconds);
        $this->store()->put(
            $this->exhaustedKey($viewerId),
            [
                'period_id' => $periodId,
                'expires_at' => now()->addSeconds($ttl)->getTimestamp(),
            ],
            $ttl,
        );
    }

    /** @return list<string> */
    private function feedHashes(int $viewerId): array
    {
        $value = $this->store()->get($this->hashIndexKey($viewerId));

        if (! is_array($value)) {
            return [];
        }

        return array_values(array_map('strval', $value));
    }

    private function rememberFeedHash(int $viewerId, string $filterHash, int $ttlSeconds): void
    {
        $key = $this->hashIndexKey($viewerId);
        $hashes = $this->feedHashes($viewerId);
        if (in_array($filterHash, $hashes, true)) {
            return;
        }

        $hashes[] = $filterHash;
        $this->store()->put($key, $hashes, max(1, $ttlSeconds));
    }

    private function feedKey(int $viewerId, string $filterHash): string
    {
        return "discovery:feed:{$viewerId}:{$filterHash}";
    }

    private function renderedPageKey(int $viewerId, int $page, string $filterHash): string
    {
        return "discovery:rendered:{$viewerId}:{$filterHash}:{$page}";
    }

    private function hashIndexKey(int $viewerId): string
    {
        return "discovery:feed_hashes:{$viewerId}";
    }

    private function exhaustedKey(int $viewerId): string
    {
        return "discovery:exhausted:{$viewerId}";
    }
}
