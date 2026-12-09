<?php

namespace App\Prometheus;

use Prometheus\Counter;
use Prometheus\Gauge;
use Prometheus\Histogram;
use Prometheus\Summary;
use Spatie\Prometheus\Adapters\LaravelCacheAdapter;

/**
 * Spatie's LaravelCacheAdapter::collect() fetches from cache but never assigns
 * into the in-memory stores, so only metrics registered during scrape (e.g. queue depth) appear.
 */
class LaravelPrometheusCacheAdapter extends LaravelCacheAdapter
{
    public function collect(bool $sortMetrics = true): array
    {
        $this->gauges = $this->fetch(Gauge::TYPE);
        $this->counters = $this->fetch(Counter::TYPE);
        $this->histograms = $this->fetch(Histogram::TYPE);
        $this->summaries = $this->fetch(Summary::TYPE);

        return parent::collect($sortMetrics);
    }
}
