<?php

namespace App\Services\Core\Admin;

use App\Contracts\Core\AdminStatsClientInterface;
use App\Contracts\Core\CoreHttpClientInterface;

/**
 * Platform-ops client: uses NAHSENAS_TELEGRAM_INTEGRATION_SECRET via CoreHttpClient
 * (same auth as the rest of the Telegram → Core bridge). No admin login.
 */
class AdminStatsClient implements AdminStatsClientInterface
{
    public function __construct(
        private readonly CoreHttpClientInterface $http,
    ) {}

    public function revenueReport(?string $from = null, ?string $to = null): array
    {
        $query = array_filter([
            'from' => $from,
            'to' => $to,
        ], static fn (?string $value): bool => $value !== null && $value !== '');

        return $this->http->request('GET', '/api/integration/economy/revenue-report', query: $query);
    }

    public function analyticsOverview(): array
    {
        return $this->http->request('GET', '/api/integration/analytics/overview');
    }

    public function memberPayments(int $coreUserId, ?array $statuses = null, int $limit = 20): array
    {
        $query = ['limit' => $limit];
        if ($statuses !== null && $statuses !== []) {
            $query['status'] = array_values($statuses);
        }

        $payload = $this->http->request(
            'GET',
            "/api/integration/members/{$coreUserId}/payments",
            query: $query,
        );

        $rows = $payload['data'] ?? $payload;

        return is_array($rows) ? array_values($rows) : [];
    }

    public function markPaymentPaid(int $paymentId): array
    {
        $payload = $this->http->request(
            'POST',
            "/api/integration/payments/{$paymentId}/mark-paid",
        );

        if (isset($payload['data']) && is_array($payload['data'])) {
            return $payload['data'];
        }

        return $payload;
    }
}
