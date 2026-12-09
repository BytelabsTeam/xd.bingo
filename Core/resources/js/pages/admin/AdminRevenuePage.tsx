import {
    BadgePercent,
    CircleDollarSign,
    CreditCard,
    Repeat2,
    ShoppingBag,
    TrendingUp,
    Users,
    Wallet,
} from 'lucide-react';
import { useMemo, useState, type FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { useQuery } from '@tanstack/react-query';
import { adminEconomyApi } from '@/api/admin/economy';
import {
    AdminDataTable,
    AdminEmptyState,
    AdminTableBody,
    AdminTableCell,
    AdminTableHead,
    AdminTableHeaderCell,
    AdminTableRow,
} from '@/components/admin/AdminDataTable';
import { AdminPageHeader } from '@/components/admin/AdminPageHeader';
import { AdminStatCard } from '@/components/admin/AdminStatCard';
import { AnalyticsAreaChart } from '@/components/admin/member-analytics/AnalyticsAreaChart';
import { AnalyticsBarChart } from '@/components/admin/member-analytics/AnalyticsBarChart';
import {
    AnalyticsDonutChart,
    CHART_COLORS,
} from '@/components/admin/member-analytics/AnalyticsDonutChart';
import { AnalyticsDowHourHeatmap } from '@/components/admin/member-analytics/AnalyticsDowHourHeatmap';
import { AnalyticsPanel } from '@/components/admin/member-analytics/AnalyticsPanel';
import { AnalyticsSection } from '@/components/admin/member-analytics/AnalyticsSection';
import { Button } from '@/components/ui/button';
import { JalaliDatePicker } from '@/components/ui/jalali-date-picker';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Skeleton } from '@/components/ui/skeleton';
import { useLocale } from '@/hooks/useLocale';
import type { AdminRevenueGranularity } from '@/types/admin';
import { cn, formatDateTime } from '@/lib/utils';

type Preset = '7d' | '30d' | '90d' | 'this_month' | 'this_year' | 'custom';

const PLAN_COLORS: Record<string, string> = {
    pro: CHART_COLORS.primary,
    plus: CHART_COLORS.accent,
    ultra: CHART_COLORS.warm,
    unknown: CHART_COLORS.muted,
};

const DURATION_COLORS: Record<string, string> = {
    '1_month': CHART_COLORS.primary,
    '6_months': CHART_COLORS.secondary,
    '1_year': CHART_COLORS.accent,
};

function startOfLocalDay(d: Date): Date {
    const x = new Date(d);
    x.setHours(0, 0, 0, 0);
    return x;
}

function endOfLocalDay(d: Date): Date {
    const x = new Date(d);
    x.setHours(23, 59, 59, 999);
    return x;
}

function presetRange(preset: Preset): { from?: string; to?: string } {
    const now = new Date();
    const to = endOfLocalDay(now).toISOString();

    if (preset === '7d') {
        const from = startOfLocalDay(new Date(now.getTime() - 6 * 86400000));
        return { from: from.toISOString(), to };
    }
    if (preset === '30d') {
        const from = startOfLocalDay(new Date(now.getTime() - 29 * 86400000));
        return { from: from.toISOString(), to };
    }
    if (preset === '90d') {
        const from = startOfLocalDay(new Date(now.getTime() - 89 * 86400000));
        return { from: from.toISOString(), to };
    }
    if (preset === 'this_month') {
        const from = startOfLocalDay(new Date(now.getFullYear(), now.getMonth(), 1));
        return { from: from.toISOString(), to };
    }
    if (preset === 'this_year') {
        const from = startOfLocalDay(new Date(now.getFullYear(), 0, 1));
        return { from: from.toISOString(), to };
    }

    return {};
}

function formatDelta(pct: number | null | undefined, locale: string): string | undefined {
    if (pct === null || pct === undefined) {
        return undefined;
    }
    const formatted = new Intl.NumberFormat(locale === 'fa' ? 'fa-IR' : 'en-US', {
        maximumFractionDigits: 1,
        signDisplay: 'exceptZero',
    }).format(pct);

    return `${formatted}%`;
}

function skuHeatColor(value: number, max: number): string {
    if (max <= 0 || value <= 0) {
        return 'bg-muted/40 text-muted-foreground';
    }
    const ratio = value / max;
    if (ratio >= 0.75) {
        return 'bg-emerald-600 text-white';
    }
    if (ratio >= 0.5) {
        return 'bg-emerald-500/70 text-white';
    }
    if (ratio >= 0.25) {
        return 'bg-emerald-400/45 text-foreground';
    }

    return 'bg-emerald-300/30 text-foreground';
}

export function AdminRevenuePage() {
    const { t } = useTranslation();
    const { locale } = useLocale();

    const [preset, setPreset] = useState<Preset>('30d');
    const [customFrom, setCustomFrom] = useState('');
    const [customTo, setCustomTo] = useState('');
    const [granularity, setGranularity] = useState<AdminRevenueGranularity>('auto');
    const [planCode, setPlanCode] = useState<string>('all');
    const [duration, setDuration] = useState<string>('all');

    const [query, setQuery] = useState(() => ({
        ...presetRange('30d'),
        granularity: 'auto' as AdminRevenueGranularity,
        plan_code: undefined as string | undefined,
        duration: undefined as string | undefined,
    }));

    const { data, isLoading, isError, refetch } = useQuery({
        queryKey: ['admin-revenue', query],
        queryFn: () => adminEconomyApi.revenueReport(query),
        staleTime: 60_000,
    });

    const formatIrr = (amount: number) =>
        new Intl.NumberFormat(locale === 'fa' ? 'fa-IR' : 'en-US').format(amount);

    const formatNumber = (n: number) =>
        new Intl.NumberFormat(locale === 'fa' ? 'fa-IR' : 'en-US').format(n);

    const applyFilters = (e?: FormEvent) => {
        e?.preventDefault();
        const range = preset === 'custom'
            ? {
                  from: customFrom ? new Date(customFrom).toISOString() : undefined,
                  to: customTo ? new Date(customTo).toISOString() : undefined,
              }
            : presetRange(preset);

        setQuery({
            ...range,
            granularity,
            plan_code: planCode === 'all' ? undefined : planCode,
            duration: duration === 'all' ? undefined : duration,
        });
    };

    const applyPreset = (next: Preset) => {
        setPreset(next);
        if (next === 'custom') {
            return;
        }
        const range = presetRange(next);
        setQuery((prev) => ({
            ...prev,
            ...range,
            granularity,
            plan_code: planCode === 'all' ? undefined : planCode,
            duration: duration === 'all' ? undefined : duration,
        }));
    };

    const dowLabels = useMemo(
        () =>
            [0, 1, 2, 3, 4, 5, 6].map((d) =>
                t(`admin.revenue.dow.${d}`, { defaultValue: String(d) }),
            ),
        [t],
    );

    const planDonut = useMemo(
        () =>
            (data?.by_plan ?? [])
                .filter((row) => row.revenue_irr > 0)
                .map((row) => ({
                    key: row.plan_code,
                    name: t(`admin.revenue.plans.${row.plan_code}`, {
                        defaultValue: row.plan_code,
                    }),
                    value: row.revenue_irr,
                    color: PLAN_COLORS[row.plan_code] ?? CHART_COLORS.muted,
                })),
        [data?.by_plan, t],
    );

    const durationDonut = useMemo(
        () =>
            (data?.by_duration_rows ?? [])
                .filter((row) => row.revenue_irr > 0)
                .map((row) => ({
                    key: row.duration,
                    name: t(`plans.duration.${row.duration}`, { defaultValue: row.duration }),
                    value: row.revenue_irr,
                    color: DURATION_COLORS[row.duration] ?? CHART_COLORS.muted,
                })),
        [data?.by_duration_rows, t],
    );

    const stackedPlanKeys = useMemo(() => {
        const keys = new Set<string>();
        for (const row of data?.series.by_plan ?? []) {
            Object.keys(row).forEach((k) => {
                if (k !== 'bucket') {
                    keys.add(k);
                }
            });
        }
        return [...keys].map((key) => ({
            key,
            name: t(`admin.revenue.plans.${key}`, { defaultValue: key }),
            color: PLAN_COLORS[key] ?? CHART_COLORS.muted,
        }));
    }, [data?.series.by_plan, t]);

    const stackedDurationKeys = useMemo(() => {
        const keys = new Set<string>();
        for (const row of data?.series.by_duration ?? []) {
            Object.keys(row).forEach((k) => {
                if (k !== 'bucket') {
                    keys.add(k);
                }
            });
        }
        return [...keys].map((key) => ({
            key,
            name: t(`plans.duration.${key}`, { defaultValue: key }),
            color: DURATION_COLORS[key] ?? CHART_COLORS.muted,
        }));
    }, [data?.series.by_duration, t]);

    const skuHeat = useMemo(() => {
        const plans = ['pro', 'plus', 'ultra'] as const;
        const durations = ['1_month', '6_months', '1_year'] as const;
        const lookup = new Map(
            (data?.sku_matrix ?? []).map((row) => [
                `${row.plan_code}|${row.duration}`,
                row,
            ]),
        );
        const max = Math.max(0, ...(data?.sku_matrix ?? []).map((r) => r.revenue_irr));

        return { plans, durations, lookup, max };
    }, [data?.sku_matrix]);

    const hourBars = useMemo(
        () =>
            (data?.timing.by_hour ?? []).map((row) => ({
                key: String(row.hour),
                name: String(row.hour),
                value: row.orders,
            })),
        [data?.timing.by_hour],
    );

    const dowBars = useMemo(
        () =>
            (data?.timing.by_dow ?? []).map((row) => ({
                key: String(row.dow),
                name: dowLabels[row.dow] ?? String(row.dow),
                value: row.orders,
            })),
        [data?.timing.by_dow, dowLabels],
    );

    const kpis = data?.kpis;
    const health = data?.subscription_health;

    return (
        <div className="space-y-6">
            <AdminPageHeader
                title={t('admin.revenue.title')}
                description={t('admin.revenue.description')}
                actions={
                    <Button variant="outline" size="sm" onClick={() => void refetch()}>
                        {t('common.refresh')}
                    </Button>
                }
            />

            <form
                onSubmit={applyFilters}
                className="space-y-4 rounded-xl border border-border bg-card p-4"
            >
                <div className="flex flex-wrap gap-2">
                    {(
                        [
                            ['7d', 'preset7d'],
                            ['30d', 'preset30d'],
                            ['90d', 'preset90d'],
                            ['this_month', 'presetThisMonth'],
                            ['this_year', 'presetThisYear'],
                            ['custom', 'presetCustom'],
                        ] as const
                    ).map(([key, labelKey]) => (
                        <Button
                            key={key}
                            type="button"
                            size="sm"
                            variant={preset === key ? 'default' : 'outline'}
                            onClick={() => applyPreset(key)}
                        >
                            {t(`admin.revenue.${labelKey}`)}
                        </Button>
                    ))}
                </div>

                <div className="flex flex-wrap items-end gap-3">
                    {preset === 'custom' && (
                        <>
                            <div>
                                <label className="mb-1 block text-xs font-medium text-muted-foreground">
                                    {t('admin.revenue.from')}
                                </label>
                                <JalaliDatePicker
                                    value={customFrom}
                                    onChange={setCustomFrom}
                                    dateConstraint="today-or-before"
                                    includeTime
                                    className="min-w-[220px]"
                                />
                            </div>
                            <div>
                                <label className="mb-1 block text-xs font-medium text-muted-foreground">
                                    {t('admin.revenue.to')}
                                </label>
                                <JalaliDatePicker
                                    value={customTo}
                                    onChange={setCustomTo}
                                    dateConstraint="today-or-before"
                                    includeTime
                                    className="min-w-[220px]"
                                />
                            </div>
                        </>
                    )}

                    <div className="min-w-[140px]">
                        <label className="mb-1 block text-xs font-medium text-muted-foreground">
                            {t('admin.revenue.granularity')}
                        </label>
                        <Select
                            value={granularity}
                            onValueChange={(v) => setGranularity(v as AdminRevenueGranularity)}
                        >
                            <SelectTrigger>
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="auto">{t('admin.revenue.granularityAuto')}</SelectItem>
                                <SelectItem value="day">{t('admin.revenue.granularityDay')}</SelectItem>
                                <SelectItem value="week">{t('admin.revenue.granularityWeek')}</SelectItem>
                                <SelectItem value="month">{t('admin.revenue.granularityMonth')}</SelectItem>
                                <SelectItem value="year">{t('admin.revenue.granularityYear')}</SelectItem>
                            </SelectContent>
                        </Select>
                    </div>

                    <div className="min-w-[140px]">
                        <label className="mb-1 block text-xs font-medium text-muted-foreground">
                            {t('admin.revenue.filterPlan')}
                        </label>
                        <Select value={planCode} onValueChange={setPlanCode}>
                            <SelectTrigger>
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">{t('admin.revenue.filterAll')}</SelectItem>
                                <SelectItem value="pro">{t('admin.revenue.plans.pro')}</SelectItem>
                                <SelectItem value="plus">{t('admin.revenue.plans.plus')}</SelectItem>
                                <SelectItem value="ultra">{t('admin.revenue.plans.ultra')}</SelectItem>
                            </SelectContent>
                        </Select>
                    </div>

                    <div className="min-w-[160px]">
                        <label className="mb-1 block text-xs font-medium text-muted-foreground">
                            {t('admin.revenue.filterDuration')}
                        </label>
                        <Select value={duration} onValueChange={setDuration}>
                            <SelectTrigger>
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">{t('admin.revenue.filterAll')}</SelectItem>
                                <SelectItem value="1_month">{t('plans.duration.1_month')}</SelectItem>
                                <SelectItem value="6_months">{t('plans.duration.6_months')}</SelectItem>
                                <SelectItem value="1_year">{t('plans.duration.1_year')}</SelectItem>
                            </SelectContent>
                        </Select>
                    </div>

                    <Button type="submit">{t('admin.revenue.apply')}</Button>
                </div>

                <p className="text-xs text-muted-foreground">{t('admin.revenue.cashNote')}</p>
            </form>

            {isError && (
                <div className="rounded-lg border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-700">
                    {t('common.error')}
                </div>
            )}

            {isLoading || !data || !kpis ? (
                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    {Array.from({ length: 8 }).map((_, i) => (
                        <Skeleton key={i} className="h-28 rounded-xl" />
                    ))}
                </div>
            ) : (
                <>
                    <div className="flex flex-wrap gap-3 text-xs text-muted-foreground">
                        <span>
                            {t('admin.revenue.period')}: {formatDateTime(data.from, locale)} —{' '}
                            {formatDateTime(data.to, locale)}
                        </span>
                        <span>
                            {t('admin.revenue.granularity')}:{' '}
                            {t(`admin.revenue.granularityLabels.${data.granularity}`, {
                                defaultValue: data.granularity,
                            })}
                        </span>
                        <span>
                            {t('admin.revenue.timezone')}: {data.timezone}
                        </span>
                    </div>

                    <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                        <AdminStatCard
                            title={t('admin.revenue.kpi.revenue')}
                            value={`${formatIrr(kpis.revenue_irr)} IRR`}
                            subtitle={formatDelta(kpis.delta.revenue_irr_pct, locale)}
                            icon={CircleDollarSign}
                            iconClassName="text-emerald-600 bg-emerald-500/15"
                        />
                        <AdminStatCard
                            title={t('admin.revenue.kpi.orders')}
                            value={formatNumber(kpis.orders)}
                            subtitle={formatDelta(kpis.delta.orders_pct, locale)}
                            icon={ShoppingBag}
                            iconClassName="text-blue-600 bg-blue-500/15"
                        />
                        <AdminStatCard
                            title={t('admin.revenue.kpi.payingUsers')}
                            value={formatNumber(kpis.paying_users)}
                            subtitle={formatDelta(kpis.delta.paying_users_pct, locale)}
                            icon={Users}
                            iconClassName="text-violet-600 bg-violet-500/15"
                        />
                        <AdminStatCard
                            title={t('admin.revenue.kpi.arppu')}
                            value={`${formatIrr(kpis.arppu_irr)} IRR`}
                            subtitle={formatDelta(kpis.delta.arppu_irr_pct, locale)}
                            icon={Wallet}
                            iconClassName="text-amber-600 bg-amber-500/15"
                        />
                        <AdminStatCard
                            title={t('admin.revenue.kpi.aov')}
                            value={`${formatIrr(kpis.aov_irr)} IRR`}
                            subtitle={formatDelta(kpis.delta.aov_irr_pct, locale)}
                            icon={CreditCard}
                            iconClassName="text-sky-600 bg-sky-500/15"
                        />
                        <AdminStatCard
                            title={t('admin.revenue.kpi.discount')}
                            value={`${formatIrr(kpis.discount_irr)} IRR`}
                            subtitle={formatDelta(kpis.delta.discount_irr_pct, locale)}
                            icon={BadgePercent}
                            iconClassName="text-rose-600 bg-rose-500/15"
                        />
                        <AdminStatCard
                            title={t('admin.revenue.kpi.firstTimePayers')}
                            value={formatNumber(kpis.first_time_payers)}
                            subtitle={`${formatNumber(kpis.first_time_share_pct)}% · ${t('admin.revenue.kpi.firstTimeOrders')}: ${formatNumber(kpis.first_time_orders)}`}
                            icon={TrendingUp}
                            iconClassName="text-emerald-700 bg-emerald-500/10"
                        />
                        <AdminStatCard
                            title={t('admin.revenue.kpi.returningPayers')}
                            value={formatNumber(kpis.returning_payers)}
                            subtitle={`${t('admin.revenue.kpi.returningOrders')}: ${formatNumber(kpis.returning_orders)}`}
                            icon={Repeat2}
                            iconClassName="text-indigo-600 bg-indigo-500/15"
                        />
                    </div>

                    <AnalyticsSection
                        title={t('admin.revenue.sections.trend')}
                        description={t('admin.revenue.sections.trendDesc')}
                    >
                        <div className="grid gap-4 lg:grid-cols-2">
                            <AnalyticsPanel
                                title={t('admin.revenue.charts.revenueOverTime')}
                                subtitle={t('admin.revenue.charts.revenueOverTimeDesc')}
                            >
                                {(data.series.revenue ?? []).every((r) => r.revenue_irr === 0) ? (
                                    <AdminEmptyState message={t('admin.revenue.noData')} />
                                ) : (
                                    <AnalyticsAreaChart
                                        data={data.series.revenue}
                                        xKey="bucket"
                                        yKey="revenue_irr"
                                        gradientId="revenueFill"
                                        color={CHART_COLORS.secondary}
                                        yWidth={56}
                                        height={260}
                                    />
                                )}
                            </AnalyticsPanel>
                            <AnalyticsPanel
                                title={t('admin.revenue.charts.ordersOverTime')}
                                subtitle={t('admin.revenue.charts.ordersOverTimeDesc')}
                            >
                                {(data.series.revenue ?? []).every((r) => r.orders === 0) ? (
                                    <AdminEmptyState message={t('admin.revenue.noData')} />
                                ) : (
                                    <AnalyticsBarChart
                                        data={data.series.revenue.map((r) => ({
                                            key: r.bucket,
                                            name: r.bucket,
                                            value: r.orders,
                                        }))}
                                        color={CHART_COLORS.primary}
                                        height={260}
                                    />
                                )}
                            </AnalyticsPanel>
                        </div>
                    </AnalyticsSection>

                    <AnalyticsSection
                        title={t('admin.revenue.sections.mix')}
                        description={t('admin.revenue.sections.mixDesc')}
                    >
                        <div className="grid gap-4 lg:grid-cols-2">
                            <AnalyticsPanel title={t('admin.revenue.charts.planMix')}>
                                <AnalyticsDonutChart
                                    data={planDonut}
                                    centerLabel="IRR"
                                    centerValue={formatIrr(kpis.revenue_irr)}
                                    showLegend
                                    height={260}
                                />
                            </AnalyticsPanel>
                            <AnalyticsPanel title={t('admin.revenue.charts.durationMix')}>
                                <AnalyticsDonutChart
                                    data={durationDonut}
                                    centerLabel={t('admin.revenue.kpi.orders')}
                                    centerValue={formatNumber(kpis.orders)}
                                    showLegend
                                    height={260}
                                />
                            </AnalyticsPanel>
                            <AnalyticsPanel
                                title={t('admin.revenue.charts.planStacked')}
                                className="lg:col-span-2"
                            >
                                <AnalyticsBarChart
                                    data={(data.series.by_plan ?? []).map((row) => ({
                                        key: String(row.bucket),
                                        name: String(row.bucket),
                                        value: 0,
                                        ...row,
                                    }))}
                                    stackedKeys={stackedPlanKeys}
                                    height={280}
                                />
                            </AnalyticsPanel>
                            <AnalyticsPanel
                                title={t('admin.revenue.charts.durationStacked')}
                                className="lg:col-span-2"
                            >
                                <AnalyticsBarChart
                                    data={(data.series.by_duration ?? []).map((row) => ({
                                        key: String(row.bucket),
                                        name: String(row.bucket),
                                        value: 0,
                                        ...row,
                                    }))}
                                    stackedKeys={stackedDurationKeys}
                                    height={280}
                                />
                            </AnalyticsPanel>
                        </div>

                        <div className="mt-4">
                            <AnalyticsPanel
                                title={t('admin.revenue.charts.skuHeatmap')}
                                subtitle={t('admin.revenue.charts.skuHeatmapDesc')}
                            >
                                <div className="overflow-x-auto">
                                    <table className="w-full min-w-[420px] border-collapse text-sm">
                                        <thead>
                                            <tr>
                                                <th className="px-2 py-2 text-start text-muted-foreground">
                                                    {t('admin.revenue.colPlan')}
                                                </th>
                                                {skuHeat.durations.map((d) => (
                                                    <th
                                                        key={d}
                                                        className="px-2 py-2 text-center text-muted-foreground"
                                                    >
                                                        {t(`plans.duration.${d}`)}
                                                    </th>
                                                ))}
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {skuHeat.plans.map((plan) => (
                                                <tr key={plan} className="border-t border-border">
                                                    <td className="px-2 py-2 font-medium">
                                                        {t(`admin.revenue.plans.${plan}`)}
                                                    </td>
                                                    {skuHeat.durations.map((d) => {
                                                        const row = skuHeat.lookup.get(`${plan}|${d}`);
                                                        const value = row?.revenue_irr ?? 0;

                                                        return (
                                                            <td key={d} className="px-1 py-1">
                                                                <div
                                                                    className={cn(
                                                                        'rounded px-2 py-2 text-center text-xs font-medium tabular-nums',
                                                                        skuHeatColor(value, skuHeat.max),
                                                                    )}
                                                                    title={
                                                                        row
                                                                            ? `${formatNumber(row.orders)} · ${formatIrr(value)} IRR`
                                                                            : '—'
                                                                    }
                                                                >
                                                                    {value > 0
                                                                        ? formatIrr(value)
                                                                        : '—'}
                                                                </div>
                                                            </td>
                                                        );
                                                    })}
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            </AnalyticsPanel>
                        </div>
                    </AnalyticsSection>

                    <AnalyticsSection
                        title={t('admin.revenue.sections.timing')}
                        description={t('admin.revenue.sections.timingDesc')}
                    >
                        <div className="grid gap-4 lg:grid-cols-2">
                            <AnalyticsPanel title={t('admin.revenue.charts.byHour')}>
                                <AnalyticsBarChart data={hourBars} color={CHART_COLORS.accent} height={240} />
                            </AnalyticsPanel>
                            <AnalyticsPanel title={t('admin.revenue.charts.byDow')}>
                                <AnalyticsBarChart data={dowBars} color={CHART_COLORS.warm} height={240} />
                            </AnalyticsPanel>
                            <AnalyticsPanel
                                title={t('admin.revenue.charts.dowHour')}
                                subtitle={t('admin.revenue.charts.dowHourDesc')}
                                className="lg:col-span-2"
                            >
                                <AnalyticsDowHourHeatmap
                                    cells={(data.timing.dow_hour ?? []).map((c) => ({
                                        dow: c.dow,
                                        hour: c.hour,
                                        engagers: c.orders,
                                    }))}
                                    dowLabels={dowLabels}
                                />
                            </AnalyticsPanel>
                        </div>
                    </AnalyticsSection>

                    {health && (
                        <AnalyticsSection
                            title={t('admin.revenue.sections.health')}
                            description={t('admin.revenue.sections.healthDesc')}
                        >
                            <div className="mb-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                                <AdminStatCard
                                    title={t('admin.revenue.health.activePaid')}
                                    value={formatNumber(health.active_paid)}
                                    icon={Wallet}
                                    iconClassName="text-emerald-600 bg-emerald-500/15"
                                />
                                <AdminStatCard
                                    title={t('admin.revenue.health.activeGrant')}
                                    value={formatNumber(health.active_grant)}
                                    subtitle={t('admin.revenue.health.activeGrantHint')}
                                    icon={Users}
                                    iconClassName="text-slate-600 bg-slate-500/15"
                                />
                                <AdminStatCard
                                    title={t('admin.revenue.health.estimatedMrr')}
                                    value={`${formatIrr(health.estimated_mrr_irr)} IRR`}
                                    subtitle={t('admin.revenue.health.estimatedMrrHint')}
                                    icon={TrendingUp}
                                    iconClassName="text-blue-600 bg-blue-500/15"
                                />
                                <AdminStatCard
                                    title={t('admin.revenue.health.activeTotal')}
                                    value={formatNumber(health.active_total)}
                                    icon={Repeat2}
                                    iconClassName="text-violet-600 bg-violet-500/15"
                                />
                            </div>
                            <div className="grid gap-4 lg:grid-cols-2">
                                <AnalyticsPanel title={t('admin.revenue.health.bySource')}>
                                    <AnalyticsDonutChart
                                        data={Object.entries(health.by_source).map(([key, value]) => ({
                                            key,
                                            name: t(`admin.revenue.sources.${key}`, {
                                                defaultValue: key,
                                            }),
                                            value,
                                        }))}
                                        showLegend
                                        height={240}
                                    />
                                </AnalyticsPanel>
                                <AnalyticsPanel title={t('admin.revenue.health.byPlanPaid')}>
                                    <AnalyticsBarChart
                                        data={Object.entries(health.by_plan_paid).map(
                                            ([key, value]) => ({
                                                key,
                                                name: t(`admin.revenue.plans.${key}`, {
                                                    defaultValue: key,
                                                }),
                                                value,
                                            }),
                                        )}
                                        color={CHART_COLORS.secondary}
                                        height={240}
                                    />
                                </AnalyticsPanel>
                            </div>
                        </AnalyticsSection>
                    )}

                    <AnalyticsSection
                        title={t('admin.revenue.sections.skuTable')}
                        description={t('admin.revenue.sections.skuTableDesc')}
                    >
                        {(data.sku_matrix ?? []).length === 0 ? (
                            <AdminEmptyState message={t('admin.revenue.noData')} />
                        ) : (
                            <AdminDataTable>
                                <AdminTableHead>
                                    <AdminTableHeaderCell>
                                        {t('admin.revenue.colPlan')}
                                    </AdminTableHeaderCell>
                                    <AdminTableHeaderCell>
                                        {t('admin.revenue.colDuration')}
                                    </AdminTableHeaderCell>
                                    <AdminTableHeaderCell>
                                        {t('admin.revenue.colCount')}
                                    </AdminTableHeaderCell>
                                    <AdminTableHeaderCell>
                                        {t('admin.revenue.colBuyers')}
                                    </AdminTableHeaderCell>
                                    <AdminTableHeaderCell>
                                        {t('admin.revenue.colIrr')}
                                    </AdminTableHeaderCell>
                                    <AdminTableHeaderCell>
                                        {t('admin.revenue.colDiscount')}
                                    </AdminTableHeaderCell>
                                    <AdminTableHeaderCell>
                                        {t('admin.revenue.colAov')}
                                    </AdminTableHeaderCell>
                                    <AdminTableHeaderCell>
                                        {t('admin.revenue.colShare')}
                                    </AdminTableHeaderCell>
                                </AdminTableHead>
                                <AdminTableBody>
                                    {data.sku_matrix.map((row) => (
                                        <AdminTableRow key={`${row.plan_code}-${row.duration}`}>
                                            <AdminTableCell className="font-medium">
                                                {t(`admin.revenue.plans.${row.plan_code}`, {
                                                    defaultValue: row.plan_code,
                                                })}
                                            </AdminTableCell>
                                            <AdminTableCell>
                                                {t(`plans.duration.${row.duration}`, {
                                                    defaultValue: row.duration,
                                                })}
                                            </AdminTableCell>
                                            <AdminTableCell>{formatNumber(row.orders)}</AdminTableCell>
                                            <AdminTableCell>
                                                {formatNumber(row.unique_buyers)}
                                            </AdminTableCell>
                                            <AdminTableCell>
                                                {formatIrr(row.revenue_irr)}
                                            </AdminTableCell>
                                            <AdminTableCell>
                                                {formatIrr(row.discount_irr)}
                                            </AdminTableCell>
                                            <AdminTableCell>{formatIrr(row.aov_irr)}</AdminTableCell>
                                            <AdminTableCell>{formatNumber(row.share_pct)}%</AdminTableCell>
                                        </AdminTableRow>
                                    ))}
                                </AdminTableBody>
                            </AdminDataTable>
                        )}
                    </AnalyticsSection>

                    <AnalyticsSection title={t('admin.revenue.sections.durationDetail')}>
                        <AdminDataTable>
                            <AdminTableHead>
                                <AdminTableHeaderCell>
                                    {t('admin.revenue.colDuration')}
                                </AdminTableHeaderCell>
                                <AdminTableHeaderCell>
                                    {t('admin.revenue.colCount')}
                                </AdminTableHeaderCell>
                                <AdminTableHeaderCell>
                                    {t('admin.revenue.colIrr')}
                                </AdminTableHeaderCell>
                                <AdminTableHeaderCell>
                                    {t('admin.revenue.colEffectiveMonthly')}
                                </AdminTableHeaderCell>
                                <AdminTableHeaderCell>
                                    {t('admin.revenue.colShare')}
                                </AdminTableHeaderCell>
                            </AdminTableHead>
                            <AdminTableBody>
                                {(data.by_duration_rows ?? []).map((row) => (
                                    <AdminTableRow key={row.duration}>
                                        <AdminTableCell className="font-medium">
                                            {t(`plans.duration.${row.duration}`, {
                                                defaultValue: row.duration,
                                            })}
                                        </AdminTableCell>
                                        <AdminTableCell>{formatNumber(row.orders)}</AdminTableCell>
                                        <AdminTableCell>{formatIrr(row.revenue_irr)}</AdminTableCell>
                                        <AdminTableCell>
                                            {formatIrr(row.effective_monthly_irr)}
                                        </AdminTableCell>
                                        <AdminTableCell>{formatNumber(row.share_pct)}%</AdminTableCell>
                                    </AdminTableRow>
                                ))}
                            </AdminTableBody>
                        </AdminDataTable>
                    </AnalyticsSection>
                </>
            )}
        </div>
    );
}
