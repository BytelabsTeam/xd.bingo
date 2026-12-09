<?php

namespace App\Providers;

use App\Collectors\NahsenasQueueDepthCollector;
use App\Prometheus\LaravelPrometheusCacheAdapter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\ServiceProvider;
use Prometheus\CollectorRegistry;
use Prometheus\Storage\InMemory;
use Spatie\Prometheus\Facades\Prometheus;

class PrometheusServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        if (! config('monitoring.enabled', false)) {
            return;
        }

        $this->app->scoped(CollectorRegistry::class, function (): CollectorRegistry {
            $store = config('prometheus.cache');

            $adapter = $store === null || $store === ''
                ? new InMemory
                : new LaravelPrometheusCacheAdapter(Cache::resolve($store));

            return new CollectorRegistry($adapter, false);
        });

        Prometheus::registerCollectorClasses([
            NahsenasQueueDepthCollector::class,
        ]);
    }
}
