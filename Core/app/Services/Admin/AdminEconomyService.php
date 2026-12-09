<?php

namespace App\Services\Admin;

use App\Enums\PaymentStatus;
use App\Enums\PlanDuration;
use App\Enums\SubscriptionSource;
use App\Enums\SubscriptionStatus;
use App\Http\Resources\AdminRevenueReportResource;
use App\Models\MemberSubscription;
use App\Models\Payment;
use App\Services\Plan\PlanPriceCalculator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class AdminEconomyService
{
    private const REPORT_TIMEZONE = 'Asia/Tehran';

    private const PAID_PLAN_CODES = ['pro', 'plus', 'ultra'];

    /**
     * Cash revenue + subscription health for the admin revenue page.
     *
     * Cash rules (strict):
     * - Only PaymentStatus::Paid
     * - Bucketed by paid_at (never created_at)
     * - amount_irr = net charged; discount_amount_irr tracked separately
     * - Admin/reward/referral grants never enter cash KPIs
     *
     * @param  'day'|'week'|'month'|'year'|'auto'|null  $granularity
     */
    public function revenueReport(
        ?Carbon $from = null,
        ?Carbon $to = null,
        ?string $granularity = 'auto',
        ?string $planCode = null,
        ?string $duration = null,
    ): AdminRevenueReportResource {
        $tz = self::REPORT_TIMEZONE;

        $to = ($to ?? now($tz))->copy()->timezone($tz)->endOfDay();
        $from = ($from ?? now($tz)->subDays(29))->copy()->timezone($tz)->startOfDay();

        if ($from->greaterThan($to)) {
            [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
        }

        $granularity = $this->resolveGranularity($granularity, $from, $to);
        $fromUtc = $from->copy()->utc();
        $toUtc = $to->copy()->utc();

        $periodLengthSeconds = max(1, $toUtc->diffInSeconds($fromUtc));
        $previousTo = $fromUtc->copy()->subSecond();
        $previousFrom = $previousTo->copy()->subSeconds($periodLengthSeconds);

        $currentPayments = $this->paidPaymentsBetween($fromUtc, $toUtc, $planCode, $duration);
        $previousPayments = $this->paidPaymentsBetween($previousFrom, $previousTo, $planCode, $duration);

        $currentKpis = $this->buildKpis($currentPayments, $fromUtc);
        $previousKpis = $this->buildKpis($previousPayments, $previousFrom);

        $byDurationCompat = $this->groupByDurationCompat($currentPayments);
        $byPlan = $this->groupByPlan($currentPayments);
        $byDuration = $this->groupByDuration($currentPayments);
        $skuMatrix = $this->buildSkuMatrix($currentPayments);

        return new AdminRevenueReportResource([
            'from' => $from->toIso8601String(),
            'to' => $to->toIso8601String(),
            'granularity' => $granularity,
            'timezone' => $tz,
            'filters' => [
                'plan_code' => $planCode,
                'duration' => $duration,
            ],
            'definitions' => [
                'cash_basis' => 'Paid payments only; timed by paid_at in Asia/Tehran buckets.',
                'currency' => 'IRR',
                'excludes' => 'Pending/Failed/Expired/Canceled payments and admin/reward/referral grants.',
                'estimated_mrr' => 'Sum of (paid live subscription net amount ÷ duration months); purchase source only.',
            ],
            'kpis' => [
                ...$currentKpis,
                'delta' => [
                    'revenue_irr_pct' => $this->pctChange($currentKpis['revenue_irr'], $previousKpis['revenue_irr']),
                    'orders_pct' => $this->pctChange($currentKpis['orders'], $previousKpis['orders']),
                    'paying_users_pct' => $this->pctChange($currentKpis['paying_users'], $previousKpis['paying_users']),
                    'arppu_irr_pct' => $this->pctChange($currentKpis['arppu_irr'], $previousKpis['arppu_irr']),
                    'aov_irr_pct' => $this->pctChange($currentKpis['aov_irr'], $previousKpis['aov_irr']),
                    'discount_irr_pct' => $this->pctChange($currentKpis['discount_irr'], $previousKpis['discount_irr']),
                ],
            ],
            'previous_period' => [
                'from' => $previousFrom->copy()->timezone($tz)->toIso8601String(),
                'to' => $previousTo->copy()->timezone($tz)->toIso8601String(),
                'revenue_irr' => $previousKpis['revenue_irr'],
                'orders' => $previousKpis['orders'],
                'paying_users' => $previousKpis['paying_users'],
            ],
            'series' => [
                'revenue' => $this->buildRevenueSeries($currentPayments, $from, $to, $granularity),
                'by_plan' => $this->buildStackedPlanSeries($currentPayments, $from, $to, $granularity),
                'by_duration' => $this->buildStackedDurationSeries($currentPayments, $from, $to, $granularity),
            ],
            'by_plan' => $byPlan,
            'by_duration_rows' => $byDuration,
            'sku_matrix' => $skuMatrix,
            'timing' => $this->buildTiming($currentPayments),
            'subscription_health' => $this->buildSubscriptionHealth(),
            // Backward-compatible keys used by integration/legacy consumers.
            'payments' => [
                'count' => $currentKpis['orders'],
                'total_irr' => $currentKpis['revenue_irr'],
            ],
            'by_duration' => $byDurationCompat,
        ]);
    }

    /**
     * @return Collection<int, Payment>
     */
    private function paidPaymentsBetween(
        Carbon $fromUtc,
        Carbon $toUtc,
        ?string $planCode,
        ?string $duration,
    ): Collection {
        return Payment::query()
            ->with(['planPrice.plan'])
            ->where('status', PaymentStatus::Paid)
            ->whereNotNull('paid_at')
            ->whereBetween('paid_at', [$fromUtc, $toUtc])
            ->when($planCode !== null && $planCode !== '', function (Builder $query) use ($planCode): void {
                $query->where(function (Builder $inner) use ($planCode): void {
                    $inner->where('meta->plan_code', $planCode)
                        ->orWhereHas('planPrice.plan', fn (Builder $plan) => $plan->where('code', $planCode));
                });
            })
            ->when($duration !== null && $duration !== '', function (Builder $query) use ($duration): void {
                $query->where(function (Builder $inner) use ($duration): void {
                    $inner->where('meta->duration', $duration)
                        ->orWhereHas('planPrice', fn (Builder $price) => $price->where('duration', $duration));
                });
            })
            ->orderBy('paid_at')
            ->get();
    }

    /**
     * @param  Collection<int, Payment>  $payments
     * @return array{
     *     revenue_irr: int,
     *     orders: int,
     *     paying_users: int,
     *     arppu_irr: int,
     *     aov_irr: int,
     *     discount_irr: int,
     *     list_revenue_irr: int,
     *     first_time_payers: int,
     *     returning_payers: int,
     *     first_time_orders: int,
     *     returning_orders: int,
     *     first_time_share_pct: float
     * }
     */
    private function buildKpis(Collection $payments, Carbon $periodFromUtc): array
    {
        $orders = $payments->count();
        $revenue = (int) $payments->sum('amount_irr');
        $discount = (int) $payments->sum(fn (Payment $p) => (int) ($p->discount_amount_irr ?? 0));
        $listRevenue = (int) $payments->sum(fn (Payment $p) => (int) ($p->base_amount_irr ?? $p->amount_irr));
        $payingUsers = $payments->pluck('user_id')->unique()->count();

        $userIds = $payments->pluck('user_id')->unique()->values();
        $firstPaidAtByUser = $this->firstPaidAtByUser($userIds);

        $firstTimeOrders = 0;
        $returningOrders = 0;
        $firstTimePayerIds = [];
        $returningPayerIds = [];

        foreach ($payments as $payment) {
            $firstPaidAt = $firstPaidAtByUser->get($payment->user_id);
            $isFirstTimePayer = $firstPaidAt !== null
                && Carbon::parse($firstPaidAt)->greaterThanOrEqualTo($periodFromUtc);

            if ($isFirstTimePayer) {
                $firstTimePayerIds[$payment->user_id] = true;
            } else {
                $returningPayerIds[$payment->user_id] = true;
            }

            $isFirstOrderEver = $firstPaidAt !== null
                && $payment->paid_at !== null
                && $payment->paid_at->getTimestamp() === Carbon::parse($firstPaidAt)->getTimestamp();

            if ($isFirstOrderEver) {
                $firstTimeOrders++;
            } else {
                $returningOrders++;
            }
        }

        $firstTimePayers = count($firstTimePayerIds);
        $returningPayers = count($returningPayerIds);

        return [
            'revenue_irr' => $revenue,
            'orders' => $orders,
            'paying_users' => $payingUsers,
            'arppu_irr' => $payingUsers > 0 ? (int) round($revenue / $payingUsers) : 0,
            'aov_irr' => $orders > 0 ? (int) round($revenue / $orders) : 0,
            'discount_irr' => $discount,
            'list_revenue_irr' => $listRevenue,
            'first_time_payers' => $firstTimePayers,
            'returning_payers' => $returningPayers,
            'first_time_orders' => $firstTimeOrders,
            'returning_orders' => $returningOrders,
            'first_time_share_pct' => $payingUsers > 0
                ? round($firstTimePayers / $payingUsers * 100, 1)
                : 0.0,
        ];
    }

    /**
     * @param  Collection<int, int|string>  $userIds
     * @return Collection<int|string, mixed>
     */
    private function firstPaidAtByUser(Collection $userIds): Collection
    {
        if ($userIds->isEmpty()) {
            return collect();
        }

        return Payment::query()
            ->where('status', PaymentStatus::Paid)
            ->whereNotNull('paid_at')
            ->whereIn('user_id', $userIds->all())
            ->groupBy('user_id')
            ->selectRaw('user_id, MIN(paid_at) as first_paid_at')
            ->pluck('first_paid_at', 'user_id');
    }

    /**
     * @param  Collection<int, Payment>  $payments
     * @return array<string, array{count: int, total_irr: int}>
     */
    private function groupByDurationCompat(Collection $payments): array
    {
        $out = [];
        foreach (PlanDuration::cases() as $case) {
            $subset = $payments->filter(fn (Payment $p) => $this->paymentDuration($p) === $case->value);
            if ($subset->isEmpty()) {
                continue;
            }
            $out[$case->value] = [
                'count' => $subset->count(),
                'total_irr' => (int) $subset->sum('amount_irr'),
            ];
        }

        return $out;
    }

    /**
     * @param  Collection<int, Payment>  $payments
     * @return list<array{plan_code: string, orders: int, revenue_irr: int, discount_irr: int, unique_buyers: int, aov_irr: int, share_pct: float}>
     */
    private function groupByPlan(Collection $payments): array
    {
        $totalRevenue = max(1, (int) $payments->sum('amount_irr'));
        $rows = [];

        foreach (self::PAID_PLAN_CODES as $code) {
            $subset = $payments->filter(fn (Payment $p) => $this->paymentPlanCode($p) === $code);
            $revenue = (int) $subset->sum('amount_irr');
            $orders = $subset->count();
            $rows[] = [
                'plan_code' => $code,
                'orders' => $orders,
                'revenue_irr' => $revenue,
                'discount_irr' => (int) $subset->sum(fn (Payment $p) => (int) ($p->discount_amount_irr ?? 0)),
                'unique_buyers' => $subset->pluck('user_id')->unique()->count(),
                'aov_irr' => $orders > 0 ? (int) round($revenue / $orders) : 0,
                'share_pct' => $payments->isEmpty() ? 0.0 : round($revenue / $totalRevenue * 100, 1),
            ];
        }

        $unknown = $payments->filter(fn (Payment $p) => ! in_array($this->paymentPlanCode($p), self::PAID_PLAN_CODES, true));
        if ($unknown->isNotEmpty()) {
            $revenue = (int) $unknown->sum('amount_irr');
            $orders = $unknown->count();
            $rows[] = [
                'plan_code' => 'unknown',
                'orders' => $orders,
                'revenue_irr' => $revenue,
                'discount_irr' => (int) $unknown->sum(fn (Payment $p) => (int) ($p->discount_amount_irr ?? 0)),
                'unique_buyers' => $unknown->pluck('user_id')->unique()->count(),
                'aov_irr' => $orders > 0 ? (int) round($revenue / $orders) : 0,
                'share_pct' => round($revenue / $totalRevenue * 100, 1),
            ];
        }

        return $rows;
    }

    /**
     * @param  Collection<int, Payment>  $payments
     * @return list<array{duration: string, orders: int, revenue_irr: int, discount_irr: int, unique_buyers: int, aov_irr: int, share_pct: float, effective_monthly_irr: int}>
     */
    private function groupByDuration(Collection $payments): array
    {
        $totalRevenue = max(1, (int) $payments->sum('amount_irr'));
        $rows = [];

        foreach (PlanDuration::cases() as $case) {
            $subset = $payments->filter(fn (Payment $p) => $this->paymentDuration($p) === $case->value);
            $revenue = (int) $subset->sum('amount_irr');
            $orders = $subset->count();
            $rows[] = [
                'duration' => $case->value,
                'orders' => $orders,
                'revenue_irr' => $revenue,
                'discount_irr' => (int) $subset->sum(fn (Payment $p) => (int) ($p->discount_amount_irr ?? 0)),
                'unique_buyers' => $subset->pluck('user_id')->unique()->count(),
                'aov_irr' => $orders > 0 ? (int) round($revenue / $orders) : 0,
                'share_pct' => $payments->isEmpty() ? 0.0 : round($revenue / $totalRevenue * 100, 1),
                'effective_monthly_irr' => $orders > 0
                    ? (int) round(($revenue / $orders) / $case->months())
                    : 0,
            ];
        }

        return $rows;
    }

    /**
     * @param  Collection<int, Payment>  $payments
     * @return list<array{plan_code: string, duration: string, orders: int, revenue_irr: int, discount_irr: int, unique_buyers: int, aov_irr: int, share_pct: float}>
     */
    private function buildSkuMatrix(Collection $payments): array
    {
        $totalRevenue = max(1, (int) $payments->sum('amount_irr'));
        $grouped = $payments->groupBy(fn (Payment $p) => $this->paymentPlanCode($p).'|'.$this->paymentDuration($p));
        $rows = [];

        foreach ($grouped as $key => $subset) {
            [$planCode, $durationKey] = explode('|', (string) $key, 2);
            $revenue = (int) $subset->sum('amount_irr');
            $orders = $subset->count();
            $rows[] = [
                'plan_code' => $planCode,
                'duration' => $durationKey,
                'orders' => $orders,
                'revenue_irr' => $revenue,
                'discount_irr' => (int) $subset->sum(fn (Payment $p) => (int) ($p->discount_amount_irr ?? 0)),
                'unique_buyers' => $subset->pluck('user_id')->unique()->count(),
                'aov_irr' => $orders > 0 ? (int) round($revenue / $orders) : 0,
                'share_pct' => round($revenue / $totalRevenue * 100, 1),
            ];
        }

        usort($rows, fn (array $a, array $b) => $b['revenue_irr'] <=> $a['revenue_irr']);

        return $rows;
    }

    /**
     * @param  Collection<int, Payment>  $payments
     * @return list<array{bucket: string, revenue_irr: int, orders: int, previous_revenue_irr: int}>
     */
    private function buildRevenueSeries(
        Collection $payments,
        Carbon $from,
        Carbon $to,
        string $granularity,
    ): array {
        $buckets = $this->emptyBuckets($from, $to, $granularity);
        foreach ($payments as $payment) {
            $key = $this->bucketKey($payment->paid_at, $granularity);
            if (! isset($buckets[$key])) {
                continue;
            }
            $buckets[$key]['revenue_irr'] += (int) $payment->amount_irr;
            $buckets[$key]['orders']++;
        }

        return array_values($buckets);
    }

    /**
     * @param  Collection<int, Payment>  $payments
     * @return list<array<string, int|string>>
     */
    private function buildStackedPlanSeries(
        Collection $payments,
        Carbon $from,
        Carbon $to,
        string $granularity,
    ): array {
        $keys = self::PAID_PLAN_CODES;
        $buckets = [];
        foreach ($this->bucketRange($from, $to, $granularity) as $bucket) {
            $row = ['bucket' => $bucket];
            foreach ($keys as $code) {
                $row[$code] = 0;
            }
            $row['unknown'] = 0;
            $buckets[$bucket] = $row;
        }

        foreach ($payments as $payment) {
            $key = $this->bucketKey($payment->paid_at, $granularity);
            if (! isset($buckets[$key])) {
                continue;
            }
            $code = $this->paymentPlanCode($payment);
            if (! in_array($code, $keys, true)) {
                $code = 'unknown';
            }
            $buckets[$key][$code] = (int) $buckets[$key][$code] + (int) $payment->amount_irr;
        }

        $hasUnknown = $payments->contains(fn (Payment $p) => ! in_array($this->paymentPlanCode($p), $keys, true));
        if (! $hasUnknown) {
            foreach ($buckets as &$row) {
                unset($row['unknown']);
            }
            unset($row);
        }

        return array_values($buckets);
    }

    /**
     * @param  Collection<int, Payment>  $payments
     * @return list<array<string, int|string>>
     */
    private function buildStackedDurationSeries(
        Collection $payments,
        Carbon $from,
        Carbon $to,
        string $granularity,
    ): array {
        $keys = array_map(fn (PlanDuration $d) => $d->value, PlanDuration::cases());
        $buckets = [];
        foreach ($this->bucketRange($from, $to, $granularity) as $bucket) {
            $row = ['bucket' => $bucket];
            foreach ($keys as $duration) {
                $row[$duration] = 0;
            }
            $buckets[$bucket] = $row;
        }

        foreach ($payments as $payment) {
            $key = $this->bucketKey($payment->paid_at, $granularity);
            if (! isset($buckets[$key])) {
                continue;
            }
            $duration = $this->paymentDuration($payment);
            if (! isset($buckets[$key][$duration])) {
                continue;
            }
            $buckets[$key][$duration] = (int) $buckets[$key][$duration] + (int) $payment->amount_irr;
        }

        return array_values($buckets);
    }

    /**
     * @param  Collection<int, Payment>  $payments
     * @return array{
     *     by_hour: list<array{hour: int, orders: int, revenue_irr: int}>,
     *     by_dow: list<array{dow: int, orders: int, revenue_irr: int}>,
     *     dow_hour: list<array{dow: int, hour: int, orders: int}>
     * }
     */
    private function buildTiming(Collection $payments): array
    {
        $byHour = array_fill(0, 24, ['orders' => 0, 'revenue_irr' => 0]);
        $byDow = array_fill(0, 7, ['orders' => 0, 'revenue_irr' => 0]);
        $dowHour = [];
        for ($d = 0; $d < 7; $d++) {
            for ($h = 0; $h < 24; $h++) {
                $dowHour["{$d}:{$h}"] = 0;
            }
        }

        foreach ($payments as $payment) {
            if ($payment->paid_at === null) {
                continue;
            }
            $local = $payment->paid_at->copy()->timezone(self::REPORT_TIMEZONE);
            $hour = (int) $local->format('G');
            // Carbon: 0 = Sunday … 6 = Saturday (matches AnalyticsDowHourHeatmap).
            $dow = (int) $local->dayOfWeek;

            $byHour[$hour]['orders']++;
            $byHour[$hour]['revenue_irr'] += (int) $payment->amount_irr;
            $byDow[$dow]['orders']++;
            $byDow[$dow]['revenue_irr'] += (int) $payment->amount_irr;
            $dowHour["{$dow}:{$hour}"]++;
        }

        return [
            'by_hour' => array_map(
                fn (int $hour, array $stats) => [
                    'hour' => $hour,
                    'orders' => $stats['orders'],
                    'revenue_irr' => $stats['revenue_irr'],
                ],
                array_keys($byHour),
                $byHour,
            ),
            'by_dow' => array_map(
                fn (int $dow, array $stats) => [
                    'dow' => $dow,
                    'orders' => $stats['orders'],
                    'revenue_irr' => $stats['revenue_irr'],
                ],
                array_keys($byDow),
                $byDow,
            ),
            'dow_hour' => collect($dowHour)
                ->map(function (int $orders, string $key) {
                    [$dow, $hour] = array_map('intval', explode(':', $key));

                    return ['dow' => $dow, 'hour' => $hour, 'orders' => $orders];
                })
                ->values()
                ->all(),
        ];
    }

    /**
     * @return array{
     *     active_paid: int,
     *     active_grant: int,
     *     active_total: int,
     *     estimated_mrr_irr: int,
     *     by_source: array<string, int>,
     *     by_plan_paid: array<string, int>
     * }
     */
    private function buildSubscriptionHealth(): array
    {
        $live = MemberSubscription::query()
            ->with(['payment', 'planPrice', 'plan'])
            ->where('status', SubscriptionStatus::Active)
            ->where(function (Builder $query): void {
                $query->whereNull('starts_at')->orWhere('starts_at', '<=', now());
            })
            ->where(function (Builder $query): void {
                $query->whereNull('ends_at')->orWhere('ends_at', '>', now());
            })
            ->get();

        $bySource = [
            SubscriptionSource::Purchase->value => 0,
            SubscriptionSource::Admin->value => 0,
            SubscriptionSource::Reward->value => 0,
            SubscriptionSource::Referral->value => 0,
        ];
        $byPlanPaid = array_fill_keys(self::PAID_PLAN_CODES, 0);
        $estimatedMrr = 0;
        $activePaid = 0;
        $activeGrant = 0;

        foreach ($live as $sub) {
            $source = $sub->source?->value ?? 'unknown';
            if (isset($bySource[$source])) {
                $bySource[$source]++;
            }

            $isPurchase = $sub->source === SubscriptionSource::Purchase;
            if ($isPurchase) {
                $activePaid++;
                $planCode = $sub->plan?->code ?? 'unknown';
                if (isset($byPlanPaid[$planCode])) {
                    $byPlanPaid[$planCode]++;
                }

                $amount = (int) ($sub->payment?->amount_irr ?? 0);
                if ($amount <= 0 && $sub->planPrice) {
                    // Fallback only when payment snapshot is missing; prefer paid amount_irr.
                    $amount = app(PlanPriceCalculator::class)->priced($sub->planPrice)->finalAmountIrr;
                }

                $duration = $sub->duration ?? $sub->planPrice?->duration;
                $months = $duration instanceof PlanDuration ? $duration->months() : 1;
                if ($amount > 0) {
                    $estimatedMrr += (int) round($amount / max(1, $months));
                }
            } else {
                $activeGrant++;
            }
        }

        return [
            'active_paid' => $activePaid,
            'active_grant' => $activeGrant,
            'active_total' => $live->count(),
            'estimated_mrr_irr' => $estimatedMrr,
            'by_source' => $bySource,
            'by_plan_paid' => $byPlanPaid,
        ];
    }

    private function paymentPlanCode(Payment $payment): string
    {
        $fromMeta = $payment->meta['plan_code'] ?? null;
        if (is_string($fromMeta) && $fromMeta !== '') {
            return $fromMeta;
        }

        return $payment->planPrice?->plan?->code ?? 'unknown';
    }

    private function paymentDuration(Payment $payment): string
    {
        $fromMeta = $payment->meta['duration'] ?? null;
        if (is_string($fromMeta) && $fromMeta !== '') {
            return $fromMeta;
        }

        $duration = $payment->planPrice?->duration;

        return $duration instanceof PlanDuration ? $duration->value : 'unknown';
    }

    /**
     * @return array<string, array{bucket: string, revenue_irr: int, orders: int}>
     */
    private function emptyBuckets(Carbon $from, Carbon $to, string $granularity): array
    {
        $buckets = [];
        foreach ($this->bucketRange($from, $to, $granularity) as $bucket) {
            $buckets[$bucket] = [
                'bucket' => $bucket,
                'revenue_irr' => 0,
                'orders' => 0,
            ];
        }

        return $buckets;
    }

    /**
     * @return list<string>
     */
    private function bucketRange(Carbon $from, Carbon $to, string $granularity): array
    {
        $cursor = $this->startOfBucket($from->copy()->timezone(self::REPORT_TIMEZONE), $granularity);
        $end = $to->copy()->timezone(self::REPORT_TIMEZONE);
        $keys = [];
        $guard = 0;

        while ($cursor->lte($end) && $guard < 5000) {
            $keys[] = $this->formatBucket($cursor, $granularity);
            $cursor = match ($granularity) {
                'week' => $cursor->addWeek(),
                'month' => $cursor->addMonth(),
                'year' => $cursor->addYear(),
                default => $cursor->addDay(),
            };
            $guard++;
        }

        return $keys;
    }

    private function bucketKey(?Carbon $paidAt, string $granularity): string
    {
        if ($paidAt === null) {
            return '';
        }

        $local = $paidAt->copy()->timezone(self::REPORT_TIMEZONE);

        return $this->formatBucket($this->startOfBucket($local, $granularity), $granularity);
    }

    private function startOfBucket(Carbon $moment, string $granularity): Carbon
    {
        return match ($granularity) {
            'week' => $moment->copy()->startOfWeek(Carbon::MONDAY),
            'month' => $moment->copy()->startOfMonth(),
            'year' => $moment->copy()->startOfYear(),
            default => $moment->copy()->startOfDay(),
        };
    }

    private function formatBucket(Carbon $start, string $granularity): string
    {
        return match ($granularity) {
            'week' => $start->toDateString(),
            'month' => $start->format('Y-m'),
            'year' => $start->format('Y'),
            default => $start->toDateString(),
        };
    }

    private function resolveGranularity(?string $granularity, Carbon $from, Carbon $to): string
    {
        if ($granularity !== null && $granularity !== '' && $granularity !== 'auto') {
            return $granularity;
        }

        $days = max(1, (int) $from->diffInDays($to) + 1);

        return match (true) {
            $days <= 45 => 'day',
            $days <= 180 => 'week',
            $days <= 800 => 'month',
            default => 'year',
        };
    }

    private function pctChange(int|float $current, int|float $previous): ?float
    {
        if ((float) $previous === 0.0) {
            return null;
        }

        return round((((float) $current - (float) $previous) / (float) $previous) * 100, 1);
    }
}
