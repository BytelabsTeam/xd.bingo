<?php

namespace App\Services\Core\Plans;

use App\Contracts\Core\CoreHttpClientInterface;
use App\Contracts\Core\PlansClientInterface;

class PlansClient implements PlansClientInterface
{
    public function __construct(
        private readonly CoreHttpClientInterface $http,
    ) {}

    public function listPlans(string $externalUserId): array
    {
        return $this->http->memberRequest('GET', '/api/plans', $externalUserId);
    }

    public function getMe(string $externalUserId): array
    {
        return $this->http->memberRequest('GET', '/api/plans/me', $externalUserId);
    }

    public function initiatePurchase(string $externalUserId, int $planPriceId, ?string $returnUrl = null): array
    {
        $body = ['plan_price_id' => $planPriceId];

        if ($returnUrl !== null && $returnUrl !== '') {
            $body['return_url'] = $returnUrl;
        }

        return $this->http->memberRequest('POST', '/api/plans/purchase/initiate', $externalUserId, $body);
    }

    public function purchaseStatus(string $externalUserId, int $paymentId): array
    {
        return $this->http->memberRequest('GET', "/api/plans/purchase/{$paymentId}", $externalUserId);
    }

    public function cancelPurchase(string $externalUserId, int $paymentId): array
    {
        return $this->http->memberRequest('POST', "/api/plans/purchase/{$paymentId}/cancel", $externalUserId);
    }
}
