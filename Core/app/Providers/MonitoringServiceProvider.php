<?php

namespace App\Providers;

use App\Listeners\AssignQueueLogContext;
use App\Listeners\RecordCacheMetrics;
use App\Listeners\RecordQueueJobMetrics;
use App\Services\Observability\DbQueryAnalyzer;
use App\Services\Observability\NahsenasMetrics;
use App\Services\Observability\ReadModelMetricsRecorder;
use App\Services\Observability\RequestMetricsContext;
use App\Services\Observability\SlowQueryLogger;
use Illuminate\Cache\Events\CacheHit;
use Illuminate\Cache\Events\CacheMissed;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class MonitoringServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Must be scoped (not singleton): CollectorRegistry is scoped per request (Spatie).
        $this->app->scoped(NahsenasMetrics::class, fn (): NahsenasMetrics => new NahsenasMetrics);

        $this->app->scoped(ReadModelMetricsRecorder::class);
    }

    public function boot(): void
    {
        if ($this->app->runningUnitTests()) {
            return;
        }

        $this->registerDatabaseListener();
        $this->registerQueueLogContextListeners();

        if (! config('monitoring.enabled', false)) {
            return;
        }

        $this->registerQueueListeners();
        $this->registerCacheListeners();
    }

    private function registerDatabaseListener(): void
    {
        $analyzer = $this->app->make(DbQueryAnalyzer::class);
        $sampleRate = (float) config('monitoring.sample_db_queries', 1.0);
        $slowMs = (int) config('monitoring.db_slow_ms', 50);
        $metricsEnabled = (bool) config('monitoring.enabled', false);

        DB::listen(function ($query) use ($analyzer, $sampleRate, $slowMs, $metricsEnabled): void {
            $seconds = $query->time / 1000;

            if ($this->app->bound(RequestMetricsContext::class)) {
                $this->app->make(RequestMetricsContext::class)->addDbTime($seconds);
            }

            $shouldSampleMetrics = $sampleRate >= 1.0 || mt_rand() / mt_getrandmax() <= $sampleRate;
            $skipPerQueryMetrics = $metricsEnabled
                && config('monitoring.skip_per_query_metrics_on_chat_send', true)
                && $this->isChatSendHotPath();

            if ($metricsEnabled && $shouldSampleMetrics && ! $skipPerQueryMetrics) {
                $metrics = $this->app->make(NahsenasMetrics::class);

                if ($metrics->enabled()) {
                    $connection = $query->connectionName ?? 'default';
                    $operation = $analyzer->operation($query->sql);
                    $tableGroup = $analyzer->tableGroup($query->sql);

                    $metrics->recordDbQuery($connection, $operation, $tableGroup, $seconds);

                    if ($query->time >= $slowMs) {
                        $metrics->recordSlowDbQuery($tableGroup, $operation);
                    }
                }
            }

            if ($query->time >= $slowMs) {
                $this->app->make(SlowQueryLogger::class)->log($query);
            }
        });
    }

    private function isChatSendHotPath(): bool
    {
        if (! $this->app->bound('request')) {
            return false;
        }

        $request = $this->app->make('request');

        if (! $request->isMethod('POST')) {
            return false;
        }

        return $request->is(
            'api/chat/messages',
            'api/direct-chat/messages',
            'api/support/messages',
        );
    }

    private function registerQueueLogContextListeners(): void
    {
        $listener = $this->app->make(AssignQueueLogContext::class);

        Event::listen(JobProcessing::class, [$listener, 'handleProcessing']);
        Event::listen(JobProcessed::class, [$listener, 'handleFinished']);
        Event::listen(JobFailed::class, [$listener, 'handleFinished']);
    }

    private function registerQueueListeners(): void
    {
        Event::listen(JobProcessing::class, [RecordQueueJobMetrics::class, 'handleProcessing']);
        Event::listen(JobProcessed::class, [RecordQueueJobMetrics::class, 'handleProcessed']);
        Event::listen(JobFailed::class, [RecordQueueJobMetrics::class, 'handleFailed']);
    }

    private function registerCacheListeners(): void
    {
        Event::listen(CacheHit::class, [RecordCacheMetrics::class, 'handleHit']);
        Event::listen(CacheMissed::class, [RecordCacheMetrics::class, 'handleMissed']);
    }
}
