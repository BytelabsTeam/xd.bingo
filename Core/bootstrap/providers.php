<?php

use App\Providers\AppServiceProvider;
use App\Providers\MonitoringServiceProvider;
use App\Providers\PrometheusServiceProvider;
use App\Providers\RealtimeServiceProvider;

return [
    AppServiceProvider::class,
    RealtimeServiceProvider::class,
    MonitoringServiceProvider::class,
    PrometheusServiceProvider::class,
];
