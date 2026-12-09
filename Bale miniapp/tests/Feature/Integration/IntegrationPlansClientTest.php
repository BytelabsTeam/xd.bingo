<?php

namespace Tests\Feature\Integration;

use App\Contracts\Core\PlansClientInterface;
use App\Exceptions\CoreApiException;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\CoreClientTestHelpers;
use Tests\TestCase;

/**
 * Integration coverage for the plans transport: verifies that PlansClient turns
 * a cancel call into the correct owner-scoped Core HTTP request (method, path,
 * integration + acting-member headers) and returns Core's payload verbatim.
 */
class IntegrationPlansClientTest extends TestCase
{
    use CoreClientTestHelpers;

    private function client(): PlansClientInterface
    {
        return app(PlansClientInterface::class);
    }

    #[Test]
    public function cancel_purchase_posts_to_the_owner_scoped_core_endpoint(): void
    {
        Http::fake([
            'https://core.test/api/plans/purchase/88/cancel' => Http::response([
                'id' => 88,
                'status' => 'Canceled',
                'amount_irr' => 1080000,
                'paid_at' => null,
            ], 200),
        ]);

        $payment = $this->client()->cancelPurchase('member-777', 88);

        $this->assertSame('Canceled', $payment['status']);
        $this->assertSame(88, $payment['id']);

        Http::assertSent(function ($request) {
            return $request->method() === 'POST'
                && $request->url() === self::CORE_BASE_URL.'/api/plans/purchase/88/cancel'
                && $request->hasHeader('Authorization', 'Bearer '.self::CORE_SECRET)
                && $request->hasHeader('X-Acting-External-User-Id', 'member-777');
        });
    }

    #[Test]
    public function cancel_purchase_raises_a_core_api_exception_on_a_not_found(): void
    {
        Http::fake([
            'https://core.test/api/plans/purchase/404/cancel' => Http::response(['message' => 'Not found'], 404),
        ]);

        $this->expectException(CoreApiException::class);

        $this->client()->cancelPurchase('member-777', 404);
    }
}
