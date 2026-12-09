<?php

namespace App\Services\Profile;

use App\Services\Observability\ReadModelMetricsRecorder;
use App\Support\ReadModelPayloadNormalizer;
use Illuminate\Support\Facades\Cache;

class ProfileResponseCache
{
    public function __construct(
        private readonly ReadModelMetricsRecorder $metrics,
    ) {}

    /**
     * @return array<string, mixed>|null
     */
    public function getOwn(int $userId): ?array
    {
        return $this->metrics->get('profile_own', function () use ($userId): ?array {
            $value = $this->store()->get($this->ownKey($userId));

            if (! is_array($value)) {
                return null;
            }

            return ReadModelPayloadNormalizer::toPlainArray($value);
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function putOwn(int $userId, array $payload): void
    {
        $normalized = ReadModelPayloadNormalizer::toPlainArray($payload);

        $this->metrics->put('profile_own', function () use ($userId, $normalized): void {
            // Forever — invalidated/warmed on write (wallet-balance style).
            $this->store()->put($this->ownKey($userId), $normalized);
        });
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getPublic(int $viewerId, int $targetId): ?array
    {
        return $this->metrics->get('profile_public', function () use ($viewerId, $targetId): ?array {
            $value = $this->store()->get($this->publicKey($viewerId, $targetId));

            if (! is_array($value)) {
                return null;
            }

            return ReadModelPayloadNormalizer::toPlainArray($value);
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function putPublic(int $viewerId, int $targetId, array $payload): void
    {
        $normalized = ReadModelPayloadNormalizer::toPlainArray($payload);
        $ttl = $this->publicTtlSeconds();

        $this->metrics->put('profile_public', function () use ($viewerId, $targetId, $normalized, $ttl): void {
            $this->store()->put(
                $this->publicKey($viewerId, $targetId),
                $normalized,
                $ttl,
            );
            $this->rememberPublicViewer($viewerId, $targetId, $ttl);
        });
    }

    public function forgetOwn(int $userId): void
    {
        $this->metrics->forget('profile_own', function () use ($userId): void {
            $this->store()->forget($this->ownKey($userId));
        });
    }

    /**
     * Drop own profile cache and every viewer-specific public profile cache for this target.
     */
    public function forgetPublicForTarget(int $targetId): void
    {
        $this->forgetOwn($targetId);

        $this->metrics->forget('profile_public', function () use ($targetId): void {
            $viewerIds = $this->publicViewerIds($targetId);
            foreach ($viewerIds as $viewerId) {
                $this->store()->forget($this->publicKey($viewerId, $targetId));
            }
            $this->store()->forget($this->publicViewersKey($targetId));
        });
    }

    private function rememberPublicViewer(int $viewerId, int $targetId, int $ttl): void
    {
        $key = $this->publicViewersKey($targetId);
        $existing = $this->store()->get($key);
        $viewerIds = is_array($existing)
            ? array_map(static fn (mixed $id): int => (int) $id, $existing)
            : [];

        if (! in_array($viewerId, $viewerIds, true)) {
            $viewerIds[] = $viewerId;
        }

        $this->store()->put($key, array_values(array_unique($viewerIds)), $ttl);
    }

    /**
     * @return list<int>
     */
    private function publicViewerIds(int $targetId): array
    {
        $existing = $this->store()->get($this->publicViewersKey($targetId));
        if (! is_array($existing)) {
            return [];
        }

        return array_values(array_unique(array_map(
            static fn (mixed $id): int => (int) $id,
            $existing,
        )));
    }

    private function ownKey(int $userId): string
    {
        return "profile:own:{$userId}";
    }

    private function publicKey(int $viewerId, int $targetId): string
    {
        return "profile:public:{$viewerId}:{$targetId}";
    }

    private function publicViewersKey(int $targetId): string
    {
        return "profile:public:viewers:{$targetId}";
    }

    private function publicTtlSeconds(): int
    {
        return (int) config('nahsenas.profile_public_cache_ttl', 60);
    }

    private function store()
    {
        return Cache::store(config('nahsenas.read_model_store', 'redis'));
    }
}
