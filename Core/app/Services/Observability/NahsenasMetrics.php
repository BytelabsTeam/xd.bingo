<?php

namespace App\Services\Observability;

use Prometheus\CollectorRegistry;
use Prometheus\Counter;
use Prometheus\Gauge;
use Prometheus\Histogram;

class NahsenasMetrics
{
    private const NAMESPACE = 'nahsenas';

    public function enabled(): bool
    {
        return (bool) config('monitoring.enabled', false);
    }

    public function recordHttpRequest(
        string $method,
        string $routeGroup,
        string $statusClass,
        float $durationSeconds,
        string $clientPlatform = 'unknown',
    ): void {
        if (! $this->enabled()) {
            return;
        }

        $this->counter('http_requests_total', 'HTTP requests', ['method', 'route_group', 'status_class', 'client_platform'])
            ->inc([$method, $routeGroup, $statusClass, $clientPlatform]);

        $this->histogram('http_request_duration_seconds', 'HTTP request duration', ['method', 'route_group', 'client_platform'])
            ->observe($durationSeconds, [$method, $routeGroup, $clientPlatform]);
    }

    public function recordHttpPhase(string $routeGroup, string $phase, float $seconds): void
    {
        $this->histogram('http_request_phase_duration_seconds', 'HTTP request phase duration', ['route_group', 'phase'])
            ->observe($seconds, [$routeGroup, $phase]);
    }

    public function recordSlowHttpRequest(string $routeGroup): void
    {
        $this->counter('http_slow_requests_total', 'Slow HTTP requests', ['route_group'])
            ->inc([$routeGroup]);
    }

    public function recordQueriesPerRequest(string $routeGroup, int $count): void
    {
        $this->histogram('db_queries_per_request', 'DB queries per HTTP request', ['route_group'])
            ->observe((float) $count, [$routeGroup]);
    }

    public function recordDbQuery(string $connection, string $operation, string $tableGroup, float $seconds): void
    {
        $this->counter('db_queries_total', 'Database queries', ['connection', 'operation'])
            ->inc([$connection, $operation]);

        $this->histogram('db_query_duration_seconds', 'Database query duration by operation', ['connection', 'operation'])
            ->observe($seconds, [$connection, $operation]);

        $this->histogram('db_query_duration_by_table_seconds', 'Database query duration by table', ['connection', 'table_group'])
            ->observe($seconds, [$connection, $tableGroup]);
    }

    public function recordSlowDbQuery(string $tableGroup, string $operation): void
    {
        $this->counter('db_slow_queries_total', 'Slow database queries', ['table_group', 'operation'])
            ->inc([$tableGroup, $operation]);
    }

    public function recordReadModel(string $keyFamily, string $operation, string $result, float $seconds): void
    {
        $this->counter('read_model_operations_total', 'Read model operations', ['key_family', 'operation'])
            ->inc([$keyFamily, $operation]);

        $this->counter('read_model_results_total', 'Read model results', ['key_family', 'result'])
            ->inc([$keyFamily, $result]);

        $this->histogram('read_model_duration_seconds', 'Read model operation duration', ['key_family', 'operation'])
            ->observe($seconds, [$keyFamily, $operation]);
    }

    public function recordCacheOperation(string $store, string $result): void
    {
        $this->counter('cache_operations_total', 'Cache operations', ['store', 'result'])
            ->inc([$store, $result]);
    }

    public function recordExternalHttp(string $target, string $statusClass, float $seconds): void
    {
        $this->counter('external_http_requests_total', 'Outbound HTTP requests', ['target', 'status_class'])
            ->inc([$target, $statusClass]);

        $this->histogram('external_http_duration_seconds', 'Outbound HTTP duration', ['target', 'status_class'])
            ->observe($seconds, [$target, $statusClass]);
    }

    public function recordQueueJob(string $job, string $queue, string $status, float $durationSeconds): void
    {
        $this->counter('queue_jobs_total', 'Queue jobs', ['job', 'queue', 'status'])
            ->inc([$job, $queue, $status]);

        $this->histogram('queue_job_duration_seconds', 'Queue job duration', ['job', 'queue'])
            ->observe($durationSeconds, [$job, $queue]);
    }

    public function setQueueDepth(string $connection, string $queue, int $depth): void
    {
        $this->gauge('queue_depth', 'Queue depth', ['connection', 'queue'])
            ->set((float) $depth, [$connection, $queue]);
    }

    public function incrementRandomMatchCompleted(bool $hasFilters): void
    {
        $this->counter('random_match_completed_total', 'Random matches completed', ['has_filters'])
            ->inc([$hasFilters ? 'true' : 'false']);
    }

    public function observeRandomMatchWait(float $seconds): void
    {
        $this->histogram('random_match_wait_seconds', 'Random match queue wait time', [])
            ->observe($seconds);
    }

    public function incrementRandomMatchQueueJoin(): void
    {
        $this->counter('random_match_queue_join_total', 'Random match queue joins', [])->inc();
    }

    public function incrementRandomMatchQueueLeave(): void
    {
        $this->counter('random_match_queue_leave_total', 'Random match queue leaves', [])->inc();
    }

    public function incrementRandomMatchReveal(): void
    {
        $this->counter('random_match_reveal_total', 'Random match profile reveals', [])->inc();
    }

    public function incrementChatMessageSent(string $productLine, string $contentType): void
    {
        $this->counter('chat_messages_sent_total', 'Chat messages sent', ['product_line', 'content_type'])
            ->inc([$productLine, $contentType]);
    }

    public function incrementChatSessionEnded(string $productLine): void
    {
        $this->counter('chat_sessions_ended_total', 'Chat sessions ended', ['product_line'])
            ->inc([$productLine]);
    }

    public function incrementDirectRequest(string $action): void
    {
        $this->counter('direct_requests_total', 'Direct chat requests', ['action'])
            ->inc([$action]);
    }

    public function incrementDiscoveryListFetch(string $pageBucket): void
    {
        $this->counter('discovery_list_fetches_total', 'Discovery list fetches', ['page_bucket'])
            ->inc([$pageBucket]);
    }

    public function incrementAiMatchListFetch(): void
    {
        $this->counter('ai_match_list_fetch_total', 'AI Match list fetches', [])->inc();
    }

    public function incrementAiMatchUnlock(): void
    {
        $this->counter('ai_match_unlock_total', 'AI Match profile unlocks', [])->inc();
    }

    public function incrementSubscriptionActivated(string $source): void
    {
        $this->counter('subscription_activated_total', 'Subscriptions activated', ['source'])
            ->inc([$source]);
    }

    public function incrementPlanQuotaExceeded(string $feature): void
    {
        $this->counter('plan_quota_exceeded_total', 'Plan quota exceeded', ['feature'])
            ->inc([$feature]);
    }

    public function incrementPaymentInitiated(string $gateway): void
    {
        $this->counter('payment_initiated_total', 'Plan purchases initiated', ['gateway'])
            ->inc([$gateway]);
    }

    public function incrementPaymentWebhook(string $gateway, string $result): void
    {
        $this->counter('payment_webhook_total', 'Payment webhooks received', ['gateway', 'result'])
            ->inc([$gateway, $result]);
    }

    public function incrementPaymentCompleted(string $gateway): void
    {
        $this->counter('payment_completed_total', 'Plan purchases completed (paid)', ['gateway'])
            ->inc([$gateway]);
    }

    public function incrementPaymentFailed(string $gateway, string $reason): void
    {
        $this->counter('payment_failed_total', 'Plan purchases failed', ['gateway', 'reason'])
            ->inc([$gateway, $reason]);
    }

    public function addPaymentRevenue(string $gateway, int $amountIrr): void
    {
        $this->counter('payment_revenue_irr_total', 'Gateway revenue in Rial', ['gateway'])
            ->incBy($amountIrr, [$gateway]);
    }

    public function incrementIntegrationMemberSync(string $platform, string $outcome): void
    {
        $this->counter('integration_member_sync_total', 'Integration member sync', ['platform', 'outcome'])
            ->inc([$platform, $outcome]);
    }

    public function incrementIntegrationInboundAuth(string $platform, string $result): void
    {
        $this->counter('integration_inbound_auth_total', 'Integration inbound auth', ['platform', 'result'])
            ->inc([$platform, $result]);
    }

    public function recordIntegrationWebhookHttp(string $platform, string $statusClass, float $seconds): void
    {
        $this->counter('integration_webhook_http_requests_total', 'Integration webhook HTTP', ['platform', 'status_class'])
            ->inc([$platform, $statusClass]);

        $this->histogram('integration_webhook_http_duration_seconds', 'Integration webhook HTTP duration', ['platform'])
            ->observe($seconds, [$platform]);
    }

    public function incrementIntegrationWebhookDispatched(string $platform, string $eventType): void
    {
        $this->counter('integration_webhook_dispatched_total', 'Integration webhooks dispatched', ['platform', 'event_type'])
            ->inc([$platform, $eventType]);
    }

    public function incrementIntegrationWebhookSyncFailure(string $platform, string $eventType): void
    {
        $this->counter('integration_webhook_sync_failures_total', 'Integration webhook sync failures queued for retry', ['platform', 'event_type'])
            ->inc([$platform, $eventType]);
    }

    public function incrementRealtimeEventPublished(string $eventName, string $category): void
    {
        $this->counter('realtime_events_published_total', 'Realtime WebSocket events published', ['event', 'category'])
            ->inc([$eventName, $category]);
    }

    public function incrementRealtimeBridgeTokenMinted(string $platform, string $result): void
    {
        $this->counter('realtime_bridge_tokens_minted_total', 'Realtime bridge tokens minted', ['platform', 'result'])
            ->inc([$platform, $result]);
    }

    public function incrementIntegrationMemberTokenMinted(string $platform, string $result): void
    {
        $this->counter('integration_member_tokens_minted_total', 'Integration member tokens minted', ['platform', 'result'])
            ->inc([$platform, $result]);
    }

    public function recordChatRealtimePublishDuration(float $seconds): void
    {
        $this->histogram('chat_realtime_publish_duration_seconds', 'Chat realtime publish duration in hot job', [])
            ->observe($seconds, []);
    }

    public function recordChatPersistLatency(float $seconds): void
    {
        $this->histogram('chat_persist_latency_seconds', 'Chat accept to persist latency', [])
            ->observe($seconds, []);
    }

    public function incrementReferralQualified(): void
    {
        $this->counter('referrals_qualified_total', 'Qualified referrals', [])->inc();
    }

    public function incrementPhoneOtp(string $action): void
    {
        $this->counter('phone_otp_requests_total', 'Phone OTP requests', ['action'])
            ->inc([$action]);
    }

    /**
     * @param  list<string>  $labelNames
     */
    private function counter(string $name, string $help, array $labelNames): Counter
    {
        return $this->registry()->getOrRegisterCounter(self::NAMESPACE, $name, $help, $labelNames);
    }

    /**
     * @param  list<string>  $labelNames
     */
    private function histogram(string $name, string $help, array $labelNames): Histogram
    {
        $buckets = str_contains($name, 'wait') || str_contains($name, 'job_duration')
            ? config('monitoring.duration_histogram_buckets')
            : config('monitoring.histogram_buckets');

        return $this->registry()->getOrRegisterHistogram(
            self::NAMESPACE,
            $name,
            $help,
            $labelNames,
            $buckets,
        );
    }

    /**
     * @param  list<string>  $labelNames
     */
    private function gauge(string $name, string $help, array $labelNames): Gauge
    {
        return $this->registry()->getOrRegisterGauge(self::NAMESPACE, $name, $help, $labelNames);
    }

    private function registry(): CollectorRegistry
    {
        if (! $this->enabled()) {
            throw new \RuntimeException('Prometheus metrics are disabled.');
        }

        return app(CollectorRegistry::class);
    }
}
