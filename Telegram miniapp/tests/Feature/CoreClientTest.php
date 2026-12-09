<?php

namespace Tests\Feature;

use App\Services\Core\NahsenasCoreClient;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\CoreClientTestHelpers;
use Tests\TestCase;
use Illuminate\Support\Facades\Http;

class CoreClientTest extends TestCase
{
    use CoreClientTestHelpers;

    #[Test]
    public function it_sends_integration_headers_to_core(): void
    {
        Http::fake([
            'https://core.test/api/account/me' => Http::response(['id' => 5], 200),
        ]);

        $client = app(NahsenasCoreClient::class);
        $result = $client->me('999');

        $this->assertSame(5, $result['id']);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://core.test/api/account/me'
                && $request->hasHeader('Authorization', 'Bearer test-telegram-secret')
                && $request->hasHeader('X-Acting-External-User-Id', '999');
        });
    }

    #[Test]
    public function it_sends_get_query_params_for_location_cities(): void
    {
        Http::fake([
            'https://core.test/api/location/cities*' => Http::response([
                ['id' => 1, 'name' => 'تبریز', 'slug' => 'tbryz'],
            ], 200),
        ]);

        $client = app(NahsenasCoreClient::class);
        $result = $client->listCities(1);

        $this->assertCount(1, $result);
        $this->assertSame('tbryz', $result[0]['slug']);

        Http::assertSent(function ($request) {
            return $request->method() === 'GET'
                && $request->url() === 'https://core.test/api/location/cities?province_id=1'
                && $request->body() === '';
        });
    }

    #[Test]
    public function it_maps_plan_gate_access_denied_exception(): void
    {
        Http::fake([
            'https://core.test/api/random-match/reveal' => Http::response([
                'message' => 'Plan required.',
                'code' => 'plan.access_denied',
                'params' => ['feature' => 'random_match'],
            ], 403),
        ]);

        $this->expectException(\App\Exceptions\PlanGateException::class);

        app(NahsenasCoreClient::class)->revealRandomMatch('123', 42);
    }
}
