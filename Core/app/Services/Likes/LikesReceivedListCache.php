<?php

namespace App\Services\Likes;

use App\Services\Observability\ReadModelMetricsRecorder;
use Illuminate\Contracts\Cache\Repository;

class LikesReceivedListCache
{
    private const TTL_SECONDS = 3600;

    public function __construct(
        private readonly ReadModelMetricsRecorder $metrics,
    ) {}

    /** @return array<string, mixed>|null */
    public function get(int $viewerId): ?array
    {
        return $this->metrics->get('likes_received', function () use ($viewerId): ?array {
            $value = $this->store()->get($this->key($viewerId));

            if (! is_array($value)) {
                return null;
            }

            $value = $this->normalize($value);

            if (! $this->isValid($value)) {
                $this->store()->forget($this->key($viewerId));

                return null;
            }

            return $value;
        });
    }

    /** @param  array<string, mixed>  $payload */
    public function put(int $viewerId, array $payload): void
    {
        $payload = $this->normalize($payload);

        $this->metrics->put('likes_received', function () use ($viewerId, $payload): void {
            $this->store()->put($this->key($viewerId), $payload, self::TTL_SECONDS);
        });
    }

    public function forget(int $viewerId): void
    {
        $this->metrics->forget('likes_received', function () use ($viewerId): void {
            $this->store()->forget($this->key($viewerId));
        });

        // Lazy rebuild — do not sync-warm bootstrap (avoids re-running likes count on every like).
        app(\App\Services\Miniapp\MiniappBootstrapCacheInvalidator::class)->forgetBootstrap($viewerId);
    }

    public function forgetPair(int $userAId, int $userBId): void
    {
        $this->metrics->forget('likes_received', function () use ($userAId): void {
            $this->store()->forget($this->key($userAId));
        });
        $this->metrics->forget('likes_received', function () use ($userBId): void {
            $this->store()->forget($this->key($userBId));
        });

        $invalidator = app(\App\Services\Miniapp\MiniappBootstrapCacheInvalidator::class);
        $invalidator->forgetBootstrap($userAId);
        $invalidator->forgetBootstrap($userBId);
    }

    private function store(): Repository
    {
        return cache()->store(config('nahsenas.read_model_store', 'redis'));
    }

    private function key(int $viewerId): string
    {
        return "likes:received:{$viewerId}";
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function normalize(array $payload): array
    {
        if (isset($payload['data']) && is_array($payload['data']) && ! array_key_exists('items', $payload)) {
            $payload = $payload['data'];
        }

        return json_decode(json_encode($payload, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function isValid(array $payload): bool
    {
        return array_key_exists('items', $payload)
            && is_array($payload['items'])
            && array_is_list($payload['items']);
    }
}
