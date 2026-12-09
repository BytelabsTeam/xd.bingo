<?php

namespace App\Contracts\Core;

interface AdminStatsClientInterface
{
    /**
     * @return array<string, mixed>
     */
    public function revenueReport(?string $from = null, ?string $to = null): array;

    /**
     * @return array<string, mixed>
     */
    public function analyticsOverview(): array;

    /**
     * @param  list<string>|null  $statuses
     * @return list<array<string, mixed>>
     */
    public function memberPayments(int $coreUserId, ?array $statuses = null, int $limit = 20): array;

    /**
     * @return array<string, mixed>
     */
    public function markPaymentPaid(int $paymentId): array;
}
