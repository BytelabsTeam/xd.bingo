<?php

namespace App\Contracts\Core;

interface PlansClientInterface
{
    /**
     * Purchasable subscription catalog (Free omitted).
     *
     * @return array<string, mixed>
     */
    public function listPlans(string $externalUserId): array;

    /**
     * Current subscription / scheduled / entitlements / remaining_quotas.
     *
     * @return array<string, mixed>
     */
    public function getMe(string $externalUserId): array;

    /**
     * Start a plan purchase; core creates a gateway invoice and returns redirect_url.
     *
     * @return array<string, mixed>
     */
    public function initiatePurchase(string $externalUserId, int $planPriceId, ?string $returnUrl = null): array;

    /**
     * Current status of a payment, scoped to the acting member.
     *
     * @return array<string, mixed>
     */
    public function purchaseStatus(string $externalUserId, int $paymentId): array;

    /**
     * Cancel an abandoned pending purchase. Core re-verifies with the gateway first.
     *
     * @return array<string, mixed>
     */
    public function cancelPurchase(string $externalUserId, int $paymentId): array;
}
