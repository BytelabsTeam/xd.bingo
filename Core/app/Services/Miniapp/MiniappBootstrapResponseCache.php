<?php

namespace App\Services\Miniapp;

use App\Services\Observability\ReadModelMetricsRecorder;
use App\Support\ReadModelPayloadNormalizer;
use Illuminate\Support\Facades\Cache;

class MiniappBootstrapResponseCache
{
    public function __construct(
        private readonly ReadModelMetricsRecorder $metrics,
    ) {}

    /**
     * @return array<string, mixed>|null
     */
    public function get(int $userId): ?array
    {
        return $this->metrics->get('miniapp_bootstrap', function () use ($userId): ?array {
            $value = $this->store()->get($this->key($userId));

            if (! is_array($value)) {
                return null;
            }

            return ReadModelPayloadNormalizer::toPlainArray($value);
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function put(int $userId, array $payload): void
    {
        $normalized = ReadModelPayloadNormalizer::toPlainArray($payload);

        $this->metrics->put('miniapp_bootstrap', function () use ($userId, $normalized): void {
            // Forever — invalidated/warmed when bootstrap-related data changes.
            $this->store()->put($this->key($userId), $normalized);
        });
    }

    public function forget(int $userId): void
    {
        $this->metrics->forget('miniapp_bootstrap', function () use ($userId): void {
            $this->store()->forget($this->key($userId));
        });
    }

    private function key(int $userId): string
    {
        return "miniapp:bootstrap:{$userId}";
    }

    private function store()
    {
        return Cache::store(config('nahsenas.read_model_store', 'redis'));
    }
}
