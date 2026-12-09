import { useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useQuery } from '@tanstack/react-query';
import {
    Activity,
    AlertTriangle,
    Coins,
    Layers,
    MessageSquare,
    ShieldAlert,
    Sparkles,
    Target,
    Wallet,
} from 'lucide-react';
import { adminMembersApi } from '@/api/admin/members';
import { AdminEmptyState } from '@/components/admin/AdminDataTable';
import { AdminStatCard } from '@/components/admin/AdminStatCard';
import { AnalyticsAreaChart } from '@/components/admin/member-analytics/AnalyticsAreaChart';
import { AnalyticsBarChart } from '@/components/admin/member-analytics/AnalyticsBarChart';
import {
    AnalyticsDonutChart,
} from '@/components/admin/member-analytics/AnalyticsDonutChart';
import { AnalyticsDowHourHeatmap } from '@/components/admin/member-analytics/AnalyticsDowHourHeatmap';
import { AnalyticsFunnelChart } from '@/components/admin/member-analytics/AnalyticsFunnelChart';
import { AnalyticsPanel } from '@/components/admin/member-analytics/AnalyticsPanel';
import { AnalyticsStatBars } from '@/components/admin/member-analytics/AnalyticsStatBars';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import { Skeleton } from '@/components/ui/skeleton';
import { useLocale } from '@/hooks/useLocale';
import { cn, formatCoins, formatDateTime } from '@/lib/utils';
import type { AdminMemberAnalyticsRange } from '@/types/admin';
import type { Member360Tab } from './types';
import { MEMBER_360_ANALYTICS_RANGES } from './types';

interface Member360AnalyticsTabProps {
    userId: number;
    onNavigateTab?: (tab: Member360Tab) => void;
}

const FEATURE_CHART_COLORS = [
    '#60a5fa',
    '#f472b6',
    '#a78bfa',
    '#34d399',
    '#fbbf24',
    '#fb7185',
    '#22d3ee',
    '#94a3b8',
    '#2dd4bf',
    '#c084fc',
    '#fdba74',
    '#86efac',
    '#67e8f9',
];

const STATUS_BADGE: Record<string, string> = {
    never: 'bg-muted text-muted-foreground',
    tried: 'bg-amber-500/15 text-amber-700',
    adopted: 'bg-emerald-500/15 text-emerald-700',
    power: 'bg-violet-500/15 text-violet-700',
};

function formatHours(value: number | null | undefined, t: (k: string, o?: Record<string, unknown>) => string): string {
    if (value === null || value === undefined) {
        return t('admin.member360.analytics.na');
    }
    if (value < 1) {
        return t('admin.member360.analytics.minutes', { count: Math.round(value * 60) });
    }
    if (value < 48) {
        return t('admin.member360.analytics.hoursValue', { count: Math.round(value * 10) / 10 });
    }

    return t('admin.member360.analytics.daysValue', { count: Math.round((value / 24) * 10) / 10 });
}

export function Member360AnalyticsTab({ userId, onNavigateTab }: Member360AnalyticsTabProps) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const [range, setRange] = useState<AdminMemberAnalyticsRange>('30d');

    const { data, isLoading, isError } = useQuery({
        queryKey: ['admin-member-user-analytics', userId, range],
        queryFn: () => adminMembersApi.analytics(userId, range),
        enabled: userId > 0,
        staleTime: 60_000,
    });

    const featureLabel = (key: string) =>
        t(`admin.member360.analytics.features.${key}`, { defaultValue: key });

    const dowLabels = useMemo(
        () =>
            ['sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat'].map((d) =>
                t(`admin.memberAnalytics.hourly.dow.${d}`),
            ),
        [t],
    );

    if (isLoading && !data) {
        return <Skeleton className="h-[640px] w-full rounded-xl" />;
    }

    if (isError || !data) {
        return <AdminEmptyState message={t('common.error')} />;
    }

    const { health, features, activity, social_funnel, time_to_value, chat_behavior, economy_behavior, trust, chat_requests, engagement_tier } =
        data;

    const featureUsageBars = features
        .filter((f) => f.window_count > 0)
        .sort((a, b) => b.window_count - a.window_count)
        .map((f) => ({
            key: f.key,
            name: featureLabel(f.key),
            value: f.window_count,
        }));

    const featureMixDonut = features
        .filter((f) => f.window_count > 0)
        .map((f, i) => ({
            key: f.key,
            name: featureLabel(f.key),
            value: f.window_count,
            color: FEATURE_CHART_COLORS[i % FEATURE_CHART_COLORS.length],
        }));

    const featureSpendBars = features
        .filter((f) => f.window_coins > 0)
        .sort((a, b) => b.window_coins - a.window_coins)
        .map((f) => ({
            key: f.key,
            label: featureLabel(f.key),
            value: f.window_coins,
        }));

    const adoptionTimeline = features
        .filter((f) => f.first_used_at)
        .sort((a, b) => String(a.first_used_at).localeCompare(String(b.first_used_at)))
        .map((f) => ({
            key: f.key,
            name: featureLabel(f.key),
            value: 1,
            date: f.first_used_at as string,
        }));

    const presenceTrend = activity.daily_trend.map((d) => ({
        date: d.date,
        count: d.presence_hours,
    }));

    const messagesTrend = activity.daily_trend.map((d) => ({
        date: d.date,
        count: d.messages_sent,
    }));

    const hourlyPresenceBars = activity.hourly_presence.map((h) => ({
        key: String(h.hour),
        name: String(h.hour),
        value: h.count,
    }));

    const hourlyVolumeBars = activity.hourly_volume.map((h) => ({
        key: String(h.hour),
        name: String(h.hour),
        value: h.messages + h.likes + h.matches + h.chat_starts,
        messages: h.messages,
        likes: h.likes,
        matches: h.matches,
        chat_starts: h.chat_starts,
    }));

    const socialFunnelData = social_funnel.steps.map((s) => ({
        key: s.key,
        name: t(`admin.member360.analytics.socialFunnel.${s.key}`, { defaultValue: s.key }),
        count: s.count,
        percent_of_total: s.percent_of_total,
        percent_of_previous: s.percent_of_previous,
    }));

    const productLineBars = Object.entries(chat_behavior.sessions_by_product_line)
        .filter(([, v]) => v > 0)
        .map(([key, value]) => ({
            key,
            label: t(`admin.member360.productLine.${key}`, { defaultValue: key }),
            value,
        }));

    const outgoingRequestBars = Object.entries(chat_requests.outgoing.by_status).map(([key, value]) => ({
        key,
        label: t(`admin.memberAnalytics.requestStatus.${key}`, { defaultValue: key }),
        value,
    }));

    const topSpendBars = economy_behavior.top_spend_reasons.map((r) => ({
        key: r.key,
        label: t(`spendReason.${r.key}`, r.key),
        value: r.total_coins,
    }));

    const ttvItems = [
        { key: 'onboarding', value: time_to_value.hours_to_onboarding_complete },
        { key: 'firstSession', value: time_to_value.hours_to_first_session },
        { key: 'firstMatch', value: time_to_value.hours_to_first_match },
        { key: 'firstMessage', value: time_to_value.hours_to_first_message },
        { key: 'firstInboundReply', value: time_to_value.hours_to_first_inbound_reply },
        { key: 'firstSpend', value: time_to_value.hours_to_first_spend },
    ];

    return (
        <div className="space-y-6">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div className="flex flex-wrap items-center gap-2">
                    <Badge variant="secondary" className="text-sm">
                        {t(`admin.member360.analytics.persona.${data.persona}`, {
                            defaultValue: data.persona,
                        })}
                    </Badge>
                    <span className="text-xs text-muted-foreground">
                        {t('admin.member360.analytics.timezone', { tz: data.timezone })}
                    </span>
                </div>
                <div className="flex flex-wrap gap-1 rounded-lg border border-border bg-muted/40 p-1">
                    {MEMBER_360_ANALYTICS_RANGES.map((r) => (
                        <button
                            key={r}
                            type="button"
                            onClick={() => setRange(r)}
                            className={cn(
                                'rounded-md px-3 py-1.5 text-xs font-medium transition-colors',
                                range === r
                                    ? 'bg-card text-foreground shadow-sm'
                                    : 'text-muted-foreground hover:text-foreground',
                            )}
                        >
                            {t(`admin.member360.analytics.ranges.${r}`)}
                        </button>
                    ))}
                </div>
            </div>

            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <AdminStatCard
                    title={t('admin.member360.analytics.health.recency')}
                    value={
                        health.days_since_last_active === null
                            ? t('admin.member360.never')
                            : t('admin.member360.analytics.daysAgo', {
                                  count: health.days_since_last_active,
                              })
                    }
                    subtitle={
                        health.is_active_7d
                            ? t('admin.member360.analytics.health.active7d')
                            : health.is_active_30d
                              ? t('admin.member360.analytics.health.active30d')
                              : t('admin.member360.analytics.health.inactive')
                    }
                    icon={Activity}
                    iconClassName="text-blue-600 bg-blue-50"
                />
                <AdminStatCard
                    title={t('admin.member360.analytics.health.stickiness')}
                    value={`${health.stickiness}%`}
                    subtitle={t('admin.member360.analytics.health.activeDays', {
                        active: health.active_days,
                        window: health.window_days,
                    })}
                    icon={Sparkles}
                    iconClassName="text-violet-600 bg-violet-50"
                />
                <AdminStatCard
                    title={t('admin.member360.analytics.health.featureBreadth')}
                    value={`${health.feature_breadth}/${health.feature_breadth_total}`}
                    subtitle={
                        health.primary_feature
                            ? t('admin.member360.analytics.health.primary', {
                                  feature: featureLabel(health.primary_feature),
                              })
                            : t('admin.member360.analytics.health.noPrimary')
                    }
                    icon={Layers}
                    iconClassName="text-teal-600 bg-teal-50"
                />
                <AdminStatCard
                    title={t('admin.member360.analytics.health.payer')}
                    value={health.is_payer ? t('admin.member360.yes') : t('admin.member360.no')}
                    subtitle={t('admin.member360.analytics.health.spentPurchased', {
                        spent: formatCoins(health.lifetime_spent, locale),
                        purchased: formatCoins(health.lifetime_purchased, locale),
                    })}
                    icon={Wallet}
                    iconClassName="text-amber-600 bg-amber-50"
                />
            </div>

            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <AdminStatCard
                    title={t('admin.member360.analytics.health.activation')}
                    value={`${[
                        health.activation.onboarding_completed,
                        health.activation.first_match,
                        health.activation.first_message,
                        health.activation.first_spend,
                    ].filter(Boolean).length}/4`}
                    subtitle={[
                        health.activation.onboarding_completed && t('admin.member360.analytics.activation.onboarding'),
                        health.activation.first_match && t('admin.member360.analytics.activation.match'),
                        health.activation.first_message && t('admin.member360.analytics.activation.message'),
                        health.activation.first_spend && t('admin.member360.analytics.activation.spend'),
                    ]
                        .filter(Boolean)
                        .join(' · ') || t('admin.member360.analytics.activation.none')}
                    icon={Target}
                    iconClassName="text-emerald-600 bg-emerald-500/15"
                />
                <AdminStatCard
                    title={t('admin.member360.analytics.health.tier')}
                    value={t(`admin.memberAnalytics.tier.${engagement_tier.tier}`, {
                        defaultValue: engagement_tier.tier,
                    })}
                    subtitle={t('admin.member360.analytics.health.tierScore', {
                        score: engagement_tier.score,
                    })}
                    icon={MessageSquare}
                    iconClassName="text-sky-600 bg-sky-50"
                />
                <AdminStatCard
                    title={t('admin.member360.analytics.health.risk')}
                    value={String(health.risk.open_reports)}
                    subtitle={t('admin.member360.analytics.health.blocksReceived', {
                        count: health.risk.blocks_received,
                    })}
                    icon={ShieldAlert}
                    iconClassName="text-red-600 bg-red-500/10"
                />
                <AdminStatCard
                    title={t('admin.member360.analytics.economy.windowSpent')}
                    value={formatCoins(economy_behavior.window_spent, locale)}
                    subtitle={
                        economy_behavior.top_feature_by_coins
                            ? featureLabel(economy_behavior.top_feature_by_coins)
                            : t('admin.member360.none')
                    }
                    icon={Coins}
                    iconClassName="text-orange-600 bg-orange-50"
                />
            </div>

            <Card>
                <CardHeader className="flex flex-row flex-wrap items-center justify-between gap-2 space-y-0">
                    <div>
                        <h3 className="font-semibold">{t('admin.member360.analytics.featureUsage.title')}</h3>
                        <p className="text-xs text-muted-foreground">
                            {t('admin.member360.analytics.featureUsage.subtitle')}
                        </p>
                    </div>
                </CardHeader>
                <CardContent className="space-y-6">
                    <div className="grid gap-4 lg:grid-cols-2">
                        <AnalyticsPanel title={t('admin.member360.analytics.featureUsage.usageBars')}>
                            <AnalyticsBarChart data={featureUsageBars} height={260} color="#8b5cf6" />
                        </AnalyticsPanel>
                        <AnalyticsPanel title={t('admin.member360.analytics.featureUsage.mix')}>
                            <AnalyticsDonutChart
                                data={featureMixDonut}
                                height={260}
                                showLegend
                                centerLabel={t('admin.member360.analytics.featureUsage.actions')}
                                centerValue={featureMixDonut.reduce((s, d) => s + d.value, 0)}
                            />
                        </AnalyticsPanel>
                    </div>

                    <AnalyticsPanel title={t('admin.member360.analytics.featureUsage.spendBars')}>
                        <AnalyticsStatBars items={featureSpendBars} emptyLabel={t('admin.member360.none')} />
                    </AnalyticsPanel>

                    {adoptionTimeline.length > 0 && (
                        <AnalyticsPanel title={t('admin.member360.analytics.featureUsage.adoptionPath')}>
                            <ol className="space-y-2">
                                {adoptionTimeline.map((item, idx) => (
                                    <li key={item.key} className="flex flex-wrap items-center gap-2 text-sm">
                                        <span className="flex h-6 w-6 items-center justify-center rounded-full bg-muted text-xs font-medium">
                                            {idx + 1}
                                        </span>
                                        <span className="font-medium">{item.name}</span>
                                        <span className="text-muted-foreground">
                                            {formatDateTime(item.date, locale)}
                                        </span>
                                    </li>
                                ))}
                            </ol>
                        </AnalyticsPanel>
                    )}

                    <div className="overflow-x-auto rounded-lg border border-border">
                        <table className="w-full min-w-[720px] text-sm">
                            <thead className="bg-muted/40 text-start text-xs text-muted-foreground">
                                <tr>
                                    <th className="px-3 py-2 font-medium">{t('admin.member360.analytics.featureUsage.colFeature')}</th>
                                    <th className="px-3 py-2 font-medium">{t('admin.member360.analytics.featureUsage.colStatus')}</th>
                                    <th className="px-3 py-2 font-medium">{t('admin.member360.analytics.featureUsage.colWindow')}</th>
                                    <th className="px-3 py-2 font-medium">{t('admin.member360.analytics.featureUsage.colLifetime')}</th>
                                    <th className="px-3 py-2 font-medium">{t('admin.member360.analytics.featureUsage.colCoins')}</th>
                                    <th className="px-3 py-2 font-medium">{t('admin.member360.analytics.featureUsage.colIntensity')}</th>
                                    <th className="px-3 py-2 font-medium">{t('admin.member360.analytics.featureUsage.colLast')}</th>
                                </tr>
                            </thead>
                            <tbody>
                                {features.map((f) => (
                                    <tr key={f.key} className="border-t border-border/60">
                                        <td className="px-3 py-2">
                                            <div className="font-medium">{featureLabel(f.key)}</div>
                                            {f.paid_only_signal && (
                                                <p className="mt-0.5 flex items-center gap-1 text-[11px] text-amber-700">
                                                    <AlertTriangle className="h-3 w-3" />
                                                    {t('admin.member360.analytics.featureUsage.paidOnly')}
                                                </p>
                                            )}
                                        </td>
                                        <td className="px-3 py-2">
                                            <span
                                                className={cn(
                                                    'inline-flex rounded-full px-2 py-0.5 text-xs font-medium',
                                                    STATUS_BADGE[f.status] ?? STATUS_BADGE.never,
                                                )}
                                            >
                                                {t(`admin.member360.analytics.status.${f.status}`)}
                                            </span>
                                        </td>
                                        <td className="px-3 py-2 tabular-nums">{formatCoins(f.window_count, locale)}</td>
                                        <td className="px-3 py-2 tabular-nums">{formatCoins(f.lifetime_count, locale)}</td>
                                        <td className="px-3 py-2 tabular-nums">{formatCoins(f.window_coins, locale)}</td>
                                        <td className="px-3 py-2">
                                            <div className="h-2 w-24 overflow-hidden rounded-full bg-muted">
                                                <div
                                                    className="h-full rounded-full bg-violet-500"
                                                    style={{ width: `${Math.min(100, f.intensity)}%` }}
                                                />
                                            </div>
                                        </td>
                                        <td className="px-3 py-2 text-xs text-muted-foreground">
                                            {f.last_used_at
                                                ? formatDateTime(f.last_used_at, locale)
                                                : t('admin.member360.never')}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </CardContent>
            </Card>

            <div className="grid gap-4 lg:grid-cols-2">
                <AnalyticsPanel title={t('admin.member360.analytics.activity.presenceTrend')}>
                    <AnalyticsAreaChart data={presenceTrend} color="#8b5cf6" />
                </AnalyticsPanel>
                <AnalyticsPanel title={t('admin.member360.analytics.activity.messagesTrend')}>
                    <AnalyticsAreaChart data={messagesTrend} color="#3b82f6" />
                </AnalyticsPanel>
            </div>

            <div className="grid gap-4 lg:grid-cols-2">
                <AnalyticsPanel title={t('admin.member360.analytics.activity.hourlyPresence')}>
                    <AnalyticsBarChart data={hourlyPresenceBars} height={220} color="#a78bfa" />
                </AnalyticsPanel>
                <AnalyticsPanel title={t('admin.member360.analytics.activity.hourlyVolume')}>
                    <AnalyticsBarChart
                        data={hourlyVolumeBars}
                        height={220}
                        stackedKeys={[
                            { key: 'messages', name: t('admin.member360.analytics.activity.messages'), color: '#3b82f6' },
                            { key: 'likes', name: t('admin.member360.analytics.activity.likes'), color: '#f472b6' },
                            { key: 'matches', name: t('admin.member360.analytics.activity.matches'), color: '#34d399' },
                            { key: 'chat_starts', name: t('admin.member360.analytics.activity.chatStarts'), color: '#fbbf24' },
                        ]}
                    />
                </AnalyticsPanel>
            </div>

            <AnalyticsPanel title={t('admin.member360.analytics.activity.dowHeatmap')}>
                <AnalyticsDowHourHeatmap cells={activity.dow_hour_heatmap} dowLabels={dowLabels} />
            </AnalyticsPanel>

            <div className="grid gap-4 lg:grid-cols-2">
                <AnalyticsPanel title={t('admin.member360.analytics.socialFunnel.title')}>
                    <AnalyticsFunnelChart data={socialFunnelData} height={240} />
                    <div className="mt-3 flex flex-wrap gap-3 text-xs text-muted-foreground">
                        <span>
                            {t('admin.member360.analytics.socialFunnel.likeToMatch')}:{' '}
                            {social_funnel.like_to_match_rate ?? '—'}%
                        </span>
                        <span>
                            {t('admin.member360.analytics.socialFunnel.matchToMessage')}:{' '}
                            {social_funnel.match_to_message_rate ?? '—'}%
                        </span>
                    </div>
                </AnalyticsPanel>
                <AnalyticsPanel title={t('admin.member360.analytics.ttv.title')}>
                    <dl className="grid gap-3 sm:grid-cols-2">
                        {ttvItems.map((item) => (
                            <div key={item.key} className="rounded-lg border border-border/60 bg-card/40 p-3">
                                <dt className="text-xs text-muted-foreground">
                                    {t(`admin.member360.analytics.ttv.${item.key}`)}
                                </dt>
                                <dd className="mt-1 text-lg font-semibold">{formatHours(item.value, t)}</dd>
                            </div>
                        ))}
                    </dl>
                </AnalyticsPanel>
            </div>

            <div className="grid gap-4 lg:grid-cols-2">
                <AnalyticsPanel
                    title={t('admin.member360.analytics.chat.title')}
                    subtitle={t('admin.member360.analytics.chat.subtitle')}
                >
                    <div className="mb-4 grid grid-cols-2 gap-3 text-sm">
                        <div>
                            <p className="text-muted-foreground">{t('admin.member360.analytics.chat.sent')}</p>
                            <p className="text-xl font-bold">{formatCoins(chat_behavior.messages_sent, locale)}</p>
                        </div>
                        <div>
                            <p className="text-muted-foreground">{t('admin.member360.analytics.chat.received')}</p>
                            <p className="text-xl font-bold">{formatCoins(chat_behavior.messages_received, locale)}</p>
                        </div>
                        <div>
                            <p className="text-muted-foreground">{t('admin.member360.analytics.chat.threads')}</p>
                            <p className="text-xl font-bold">{formatCoins(chat_behavior.threads, locale)}</p>
                        </div>
                        <div>
                            <p className="text-muted-foreground">{t('admin.member360.analytics.chat.replyRate')}</p>
                            <p className="text-xl font-bold">
                                {chat_behavior.reply_attractiveness !== null
                                    ? `${chat_behavior.reply_attractiveness}%`
                                    : '—'}
                            </p>
                        </div>
                    </div>
                    <AnalyticsStatBars items={productLineBars} emptyLabel={t('admin.member360.none')} />
                    {onNavigateTab && (
                        <Button
                            variant="outline"
                            size="sm"
                            className="mt-3"
                            onClick={() => onNavigateTab('interaction')}
                        >
                            {t('admin.member360.analytics.chat.openInteraction')}
                        </Button>
                    )}
                </AnalyticsPanel>

                <AnalyticsPanel title={t('admin.member360.analytics.economy.title')}>
                    <div className="mb-4 grid grid-cols-2 gap-3 text-sm">
                        <div>
                            <p className="text-muted-foreground">{t('admin.member360.analytics.economy.grantShare')}</p>
                            <p className="text-xl font-bold">
                                {economy_behavior.grant_share_of_inflow !== null
                                    ? `${economy_behavior.grant_share_of_inflow}%`
                                    : '—'}
                            </p>
                        </div>
                        <div>
                            <p className="text-muted-foreground">{t('admin.member360.economy.lifetimePurchased')}</p>
                            <p className="text-xl font-bold">
                                {formatCoins(economy_behavior.lifetime_purchased ?? 0, locale)} IRR
                            </p>
                        </div>
                        <div>
                            <p className="text-muted-foreground">{t('admin.member360.analytics.economy.firstSpend')}</p>
                            <p className="mt-1 text-sm font-medium">
                                {economy_behavior.first_spend_at
                                    ? formatDateTime(economy_behavior.first_spend_at, locale)
                                    : t('admin.member360.never')}
                            </p>
                        </div>
                        <div>
                            <p className="text-muted-foreground">{t('admin.member360.analytics.economy.lastSpend')}</p>
                            <p className="mt-1 text-sm font-medium">
                                {economy_behavior.last_spend_at
                                    ? formatDateTime(economy_behavior.last_spend_at, locale)
                                    : t('admin.member360.never')}
                            </p>
                        </div>
                    </div>
                    <AnalyticsStatBars items={topSpendBars} emptyLabel={t('admin.member360.none')} />
                    {onNavigateTab && (
                        <Button
                            variant="outline"
                            size="sm"
                            className="mt-3"
                            onClick={() => onNavigateTab('economy')}
                        >
                            {t('admin.member360.analytics.economy.openEconomy')}
                        </Button>
                    )}
                </AnalyticsPanel>
            </div>

            <div className="grid gap-4 lg:grid-cols-2">
                <AnalyticsPanel title={t('admin.member360.analytics.chatRequests.outgoing')}>
                    <AnalyticsStatBars items={outgoingRequestBars} emptyLabel={t('admin.member360.none')} />
                </AnalyticsPanel>
                <AnalyticsPanel title={t('admin.member360.analytics.trust.title')}>
                    <div className="grid grid-cols-2 gap-3 text-sm">
                        <div>
                            <p className="text-muted-foreground">{t('admin.member360.analytics.trust.filed')}</p>
                            <p className="text-xl font-bold">{trust.reports_filed}</p>
                        </div>
                        <div>
                            <p className="text-muted-foreground">{t('admin.member360.analytics.trust.received')}</p>
                            <p className="text-xl font-bold">{trust.reports_received}</p>
                        </div>
                        <div>
                            <p className="text-muted-foreground">{t('admin.member360.analytics.trust.open')}</p>
                            <p className="text-xl font-bold">{trust.open_reports}</p>
                        </div>
                        <div>
                            <p className="text-muted-foreground">{t('admin.member360.analytics.trust.blocks')}</p>
                            <p className="text-xl font-bold">
                                {trust.blocks_given}/{trust.blocks_received}
                            </p>
                        </div>
                    </div>
                    {onNavigateTab && (
                        <div className="mt-3 flex flex-wrap gap-2">
                            <Button variant="outline" size="sm" onClick={() => onNavigateTab('trust')}>
                                {t('admin.member360.analytics.trust.openTrust')}
                            </Button>
                            <Button variant="outline" size="sm" onClick={() => onNavigateTab('matching')}>
                                {t('admin.member360.analytics.openMatching')}
                            </Button>
                        </div>
                    )}
                </AnalyticsPanel>
            </div>
        </div>
    );
}
