<?php

namespace App\Listeners;

use App\Services\Observability\NahsenasMetrics;
use Illuminate\Cache\Events\CacheHit;
use Illuminate\Cache\Events\CacheMissed;

class RecordCacheMetrics
{
    public function __construct(
        private readonly NahsenasMetrics $metrics,
    ) {}

    public function handleHit(CacheHit $event): void
    {
        if (! $this->metrics->enabled() || $this->isPrometheusRegistryKey($event->key)) {
            return;
        }

        $this->metrics->recordCacheOperation($this->storeName($event->storeName), 'hit');
    }

    public function handleMissed(CacheMissed $event): void
    {
        if (! $this->metrics->enabled() || $this->isPrometheusRegistryKey($event->key)) {
            return;
        }

        $this->metrics->recordCacheOperation($this->storeName($event->storeName), 'miss');
    }

    private function isPrometheusRegistryKey(string $key): bool
    {
        return str_contains($key, 'PROMETHEUS_');
    }

    private function storeName(?string $storeName): string
    {
        return $storeName ?? 'default';
    }
}
