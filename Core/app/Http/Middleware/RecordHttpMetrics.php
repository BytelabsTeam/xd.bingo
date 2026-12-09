<?php

namespace App\Http\Middleware;

use App\Enums\Platform;
use App\Services\Account\ClientPlatformResolver;
use App\Services\Observability\NahsenasMetrics;
use App\Services\Observability\RequestMetricsContext;
use App\Services\Observability\RouteGroupResolver;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class RecordHttpMetrics
{
    public function __construct(
        private readonly NahsenasMetrics $metrics,
        private readonly RouteGroupResolver $routeGroups,
        private readonly ClientPlatformResolver $clientPlatform,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->metrics->enabled() || $this->shouldSkip($request)) {
            return $next($request);
        }

        $response = $next($request);

        $this->recordMetrics($request, $response);

        return $response;
    }

    public function terminate(Request $request, Response $response): void
    {
        // Metrics are recorded in handle(); terminate is unreliable under php-fpm.
    }

    private function recordMetrics(Request $request, Response $response): void
    {
        if (! app()->bound(RequestMetricsContext::class)) {
            return;
        }

        $context = app(RequestMetricsContext::class);
        $startedAt = $context->startedAt ?? microtime(true);
        $duration = microtime(true) - $startedAt;

        $routeGroup = $request->attributes->get('route_group')
            ?? $this->routeGroups->resolve($request);

        $statusClass = $this->statusClass($response->getStatusCode());
        $method = $request->method();
        $platformLabel = $this->clientPlatform->metricsLabel(
            $request->attributes->get('request_platform') instanceof Platform
                ? $request->attributes->get('request_platform')
                : $this->clientPlatform->resolveFromRequest($request),
        );

        $this->metrics->recordHttpRequest($method, $routeGroup, $statusClass, $duration, $platformLabel);
        $this->metrics->recordQueriesPerRequest($routeGroup, $context->queryCount);

        $this->metrics->recordHttpPhase($routeGroup, 'db', $context->dbSeconds);
        $this->metrics->recordHttpPhase($routeGroup, 'redis', $context->redisSeconds);
        $this->metrics->recordHttpPhase($routeGroup, 'external_http', $context->externalHttpSeconds);
        $this->metrics->recordHttpPhase($routeGroup, 'app', $context->appSeconds($duration));

        $slowMs = (int) config('monitoring.http_slow_ms', 500);
        if ($duration * 1000 >= $slowMs) {
            $this->metrics->recordSlowHttpRequest($routeGroup);

            $this->writePerformanceLog('Slow HTTP request', [
                'duration_ms' => (int) round($duration * 1000),
                'db_ms' => (int) round($context->dbSeconds * 1000),
                'redis_ms' => (int) round($context->redisSeconds * 1000),
                'external_ms' => (int) round($context->externalHttpSeconds * 1000),
                'query_count' => $context->queryCount,
                'status' => $response->getStatusCode(),
            ]);
        }

        $warnQueries = (int) config('monitoring.queries_per_request_warn', 50);
        if ($context->queryCount >= $warnQueries) {
            $this->writePerformanceLog('High query count per request', [
                'query_count' => $context->queryCount,
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function writePerformanceLog(string $message, array $context): void
    {
        try {
            Log::channel('performance')->warning($message, $context);
        } catch (\Throwable) {
            // Observability must never fail the request (e.g. log file permissions).
        }
    }

    private function shouldSkip(Request $request): bool
    {
        $path = trim($request->path(), '/');
        $metricsPath = trim((string) config('monitoring.metrics_path', 'metrics'), '/');

        return $path === $metricsPath
            || str_starts_with($path, 'prometheus')
            || $request->is('build/*', 'storage/*')
            || $request->is('api/location/*');
    }

    private function statusClass(int $status): string
    {
        if ($status >= 500) {
            return '5xx';
        }

        if ($status >= 400) {
            return '4xx';
        }

        return '2xx';
    }
}
