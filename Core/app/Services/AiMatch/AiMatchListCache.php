<?php

namespace App\Services\AiMatch;

use App\Services\Observability\ReadModelMetricsRecorder;
use Illuminate\Contracts\Cache\Repository;

class AiMatchListCache
{
    private const GENERATING_LOCK_TTL_SECONDS = 120;

    private const DEFAULT_POLL_AFTER_MS = 1000;

    public function __construct(
        private readonly AiMatchPeriod $period,
        private readonly ReadModelMetricsRecorder $metrics,
    ) {}

    public function pollAfterMs(): int
    {
        return self::DEFAULT_POLL_AFTER_MS;
    }

    /** @return array<string, mixed>|null */
    public function getList(int $viewerId, string $periodKey): ?array
    {
        return $this->metrics->get('ai_match_list', function () use ($viewerId, $periodKey): ?array {
            $value = $this->store()->get($this->listKey($viewerId, $periodKey));

            if (! is_array($value)) {
                return null;
            }

            $value = $this->normalizeListPayload($value);

            if (! $this->isValidListPayload($value)) {
                $this->store()->forget($this->listKey($viewerId, $periodKey));

                return null;
            }

            return $value;
        });
    }

    /** @param  array<string, mixed>  $payload */
    public function putList(int $viewerId, string $periodKey, array $payload): void
    {
        $ttl = $this->period->ttlSeconds();
        $payload = $this->normalizeListPayload($payload);

        $this->metrics->put('ai_match_list', function () use ($viewerId, $periodKey, $payload, $ttl): void {
            $this->store()->put($this->listKey($viewerId, $periodKey), $payload, $ttl);
        });
    }

    public function forgetList(int $viewerId, string $periodKey): void
    {
        $this->metrics->forget('ai_match_list', function () use ($viewerId, $periodKey): void {
            $this->store()->forget($this->listKey($viewerId, $periodKey));
        });
    }

    public function tryAcquireGeneratingLock(int $viewerId, string $periodKey): bool
    {
        return (bool) $this->store()->add(
            $this->generatingKey($viewerId, $periodKey),
            true,
            self::GENERATING_LOCK_TTL_SECONDS,
        );
    }

    public function isGenerating(int $viewerId, string $periodKey): bool
    {
        return $this->store()->has($this->generatingKey($viewerId, $periodKey));
    }

    public function clearGeneratingLock(int $viewerId, string $periodKey): void
    {
        $this->store()->forget($this->generatingKey($viewerId, $periodKey));
    }

    private function store(): Repository
    {
        return cache()->store(config('nahsenas.read_model_store', 'redis'));
    }

    private function listKey(int $viewerId, string $periodKey): string
    {
        return "ai_match:list:{$viewerId}:{$periodKey}";
    }

    private function generatingKey(int $viewerId, string $periodKey): string
    {
        return "ai_match:generating:{$viewerId}:{$periodKey}";
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function normalizeListPayload(array $payload): array
    {
        if (isset($payload['data']) && is_array($payload['data']) && ! array_key_exists('items', $payload)) {
            $payload = $payload['data'];
        }

        return json_decode(json_encode($payload, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * Cached list payloads must be plain arrays — PHP objects (e.g. Collection)
     * do not survive Redis round-trips when cache.serializable_classes is false.
     *
     * @param  array<string, mixed>  $payload
     */
    private function isValidListPayload(array $payload): bool
    {
        return array_key_exists('items', $payload)
            && is_array($payload['items'])
            && array_is_list($payload['items'])
            && $payload['items'] !== [];
    }
}
