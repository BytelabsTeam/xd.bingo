<?php

use App\Http\Middleware\EnsureMetricsScrapeAuthorized;
use Spatie\Prometheus\Http\Middleware\AllowIps;

return [
    'enabled' => (bool) env('MONITORING_ENABLED', false),

    'urls' => [
        'default' => env('MONITORING_METRICS_PATH', 'metrics'),
    ],

    'allowed_ips' => config('monitoring.allowed_ips', []),

    'default_namespace' => 'nahsenas',

    'middleware' => [
        AllowIps::class,
        EnsureMetricsScrapeAuthorized::class,
    ],

    'actions' => [
        'render_collectors' => Spatie\Prometheus\Actions\RenderCollectorsAction::class,
    ],

    'wipe_storage_after_rendering' => false,

    'cache' => env('MONITORING_PROMETHEUS_CACHE_STORE', env('CACHE_STORE', 'redis')),
];
