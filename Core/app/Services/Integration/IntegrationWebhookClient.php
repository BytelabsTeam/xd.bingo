<?php

namespace App\Services\Integration;

use App\DTO\Integration\IntegrationWebhookPayload;
use App\Services\Observability\NahsenasMetrics;
use App\Services\Observability\RequestMetricsContext;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class IntegrationWebhookClient
{
    public function __construct(
        private readonly NahsenasMetrics $metrics,
    ) {}

    public function post(string $url, IntegrationWebhookPayload $payload, string $platform = 'unknown'): int
    {
        $timeout = (int) config('nahsenas.integration_webhook.timeout_seconds', 15);
        $started = microtime(true);

        $response = Http::timeout($timeout)
            ->acceptJson()
            ->asJson()
            ->post($url, $payload->toArray());

        $seconds = microtime(true) - $started;
        $statusClass = $response->successful() ? '2xx' : ($response->serverError() ? '5xx' : '4xx');
        $platformKey = strtolower($platform);

        if ($this->metrics->enabled()) {
            $this->metrics->recordIntegrationWebhookHttp($platformKey, $statusClass, $seconds);
            $this->metrics->recordExternalHttp('integration_webhook', $statusClass, $seconds);

            if (app()->bound(RequestMetricsContext::class)) {
                app(RequestMetricsContext::class)->addExternalHttpTime($seconds);
            }
        }

        if ($response->failed()) {
            Log::channel('integration')->warning('Integration webhook failed', [
                'status' => $response->status(),
                'event_id' => $payload->eventId,
                'platform' => $platformKey,
                'duration_ms' => (int) round($seconds * 1000),
            ]);
        }

        return $response->status();
    }
}
