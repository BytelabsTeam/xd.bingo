<?php

namespace Tests\Feature\Observability;

use App\Enums\Platform;
use App\Http\Middleware\RecordHttpMetrics;
use App\Services\Observability\NahsenasMetrics;
use App\Services\Observability\RequestMetricsContext;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Mockery;
use Tests\Concerns\IntegrationTestHelpers;
use Tests\TestCase;

class ClientPlatformMetricsTest extends TestCase
{
    use IntegrationTestHelpers;

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_record_http_metrics_uses_request_platform_attribute(): void
    {
        $this->assertMetricRecordedForRequest(
            $this->requestWithPlatformAttribute(Platform::Telegram),
            'telegram',
        );
    }

    public function test_record_http_metrics_resolves_bale_from_integration_secret(): void
    {
        $request = Request::create('/api/account/me', 'GET');
        $request->headers->set('Authorization', 'Bearer '.self::BALE_SECRET);
        $request->attributes->set('route_group', 'account.me');

        $this->assertMetricRecordedForRequest($request, 'bale');
    }

    public function test_record_http_metrics_resolves_telegram_from_x_platform_header(): void
    {
        $request = Request::create('/api/account/me', 'GET');
        $request->headers->set('Authorization', 'Bearer 1|member-token');
        $request->headers->set('X-Platform', 'telegram');
        $request->attributes->set('route_group', 'account.me');

        $this->assertMetricRecordedForRequest($request, 'telegram');
    }

    public function test_record_http_metrics_defaults_to_web_without_header(): void
    {
        $request = Request::create('/api/account/me', 'GET');
        $request->headers->set('Authorization', 'Bearer 1|member-token');
        $request->attributes->set('route_group', 'account.me');

        $this->assertMetricRecordedForRequest($request, 'web');
    }

    public function test_record_http_metrics_prefers_request_platform_over_header(): void
    {
        $request = $this->requestWithPlatformAttribute(Platform::Bale);
        $request->headers->set('X-Platform', 'telegram');

        $this->assertMetricRecordedForRequest($request, 'bale');
    }

    private function requestWithPlatformAttribute(Platform $platform): Request
    {
        $request = Request::create('/api/account/me', 'GET');
        $request->attributes->set('route_group', 'account.me');
        $request->attributes->set('request_platform', $platform);

        return $request;
    }

    private function assertMetricRecordedForRequest(Request $request, string $expectedPlatform): void
    {
        $metrics = Mockery::mock(NahsenasMetrics::class);
        $metrics->shouldReceive('enabled')->andReturn(true);
        $metrics->shouldReceive('recordHttpRequest')
            ->once()
            ->with('GET', 'account.me', '2xx', Mockery::type('float'), $expectedPlatform);
        $metrics->shouldReceive('recordQueriesPerRequest')->once();
        $metrics->shouldReceive('recordHttpPhase')->times(4);

        $this->app->instance(NahsenasMetrics::class, $metrics);

        $context = new RequestMetricsContext;
        $context->startedAt = microtime(true);
        app()->instance(RequestMetricsContext::class, $context);

        app(RecordHttpMetrics::class)->handle($request, fn () => new Response('', 200));

        $this->addToAssertionCount(1);
    }
}
