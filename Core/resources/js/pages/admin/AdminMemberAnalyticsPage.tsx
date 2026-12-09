import {
    Activity,
    HeartHandshake,
    Percent,
    Scale,
    ShieldCheck,
    UserCheck,
    Users,
    Wallet,
} from 'lucide-react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { adminAnalyticsApi } from '@/api/admin/analytics';
import { AdminPageHeader } from '@/components/admin/AdminPageHeader';
import { AdminStatCard } from '@/components/admin/AdminStatCard';
import { AnalyticsAreaChart } from '@/components/admin/member-analytics/AnalyticsAreaChart';
import { AnalyticsBarChart } from '@/components/admin/member-analytics/AnalyticsBarChart';
import { AnalyticsCacheBanner } from '@/components/admin/member-analytics/AnalyticsCacheBanner';
import {
    AnalyticsDonutChart,
    CHART_COLORS,
    GENDER_COLORS,
} from '@/components/admin/member-analytics/AnalyticsDonutChart';
import { AnalyticsDowHourHeatmap } from '@/components/admin/member-analytics/AnalyticsDowHourHeatmap';
import { AnalyticsFunnelChart } from '@/components/admin/member-analytics/AnalyticsFunnelChart';
import { AnalyticsHeatmapTable } from '@/components/admin/member-analytics/AnalyticsHeatmapTable';
import { AnalyticsMetricList } from '@/components/admin/member-analytics/AnalyticsMetricList';
import { AnalyticsPanel } from '@/components/admin/member-analytics/AnalyticsPanel';
import { AnalyticsSection } from '@/components/admin/member-analytics/AnalyticsSection';
import { AnalyticsStatBars } from '@/components/admin/member-analytics/AnalyticsStatBars';
import { AnalyticsStepList } from '@/components/admin/member-analytics/AnalyticsStepList';
import { AnalyticsTagHeatmap } from '@/components/admin/member-analytics/AnalyticsTagHeatmap';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { useLocale } from '@/hooks/useLocale';
import { formatCoins } from '@/lib/utils';

const QUERY_KEY = ['admin-member-analytics'] as const;

type HourlyWindow = 'today' | 'last_7d' | 'last_30d';

export function AdminMemberAnalyticsPage() {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const queryClient = useQueryClient();
    const [hourlyWindow, setHourlyWindow] = useState<HourlyWindow>('last_7d');

    const { data, isLoading, isError, refetch } = useQuery({
        queryKey: QUERY_KEY,
        queryFn: adminAnalyticsApi.members,
        staleTime: 15 * 60 * 1000,
    });

    const refreshMutation = useMutation({
        mutationFn: adminAnalyticsApi.refreshMembers,
        onSuccess: (fresh) => {
            queryClient.setQueryData(QUERY_KEY, fresh);
        },
    });

    const label = (ns: string, key: string) =>
        t(`admin.memberAnalytics.${ns}.${key}`, { defaultValue: key });

    return (
        <div className="space-y-6">
            <AdminPageHeader
                title={t('admin.memberAnalytics.title')}
                description={t('admin.memberAnalytics.description')}
                actions={
                    <Button variant="outline" size="sm" onClick={() => void refetch()}>
                        {t('common.refresh')}
                    </Button>
                }
            />

            <AnalyticsCacheBanner
                cachedAt={data?.meta.cached_at}
                expiresAt={data?.meta.expires_at}
                isRefreshing={refreshMutation.isPending}
                onRefresh={() => refreshMutation.mutate()}
            />

            {isError && (
                <div className="rounded-lg border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-700">
                    {t('common.error')}
                </div>
            )}

            {isLoading || !data ? (
                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    {Array.from({ length: 8 }).map((_, i) => (
                        <Skeleton key={i} className="h-28 rounded-xl" />
                    ))}
                </div>
            ) : (
                <>
                    <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                        <AdminStatCard
                            title={t('admin.memberAnalytics.summary.totalActive')}
                            value={formatCoins(data.summary.total_active_members, locale)}
                            icon={Users}
                            iconClassName="text-blue-600 bg-blue-50"
                        />
                        <AdminStatCard
                            title={t('admin.memberAnalytics.summary.genderBalance')}
                            value={`${data.summary.gender_balance_score}%`}
                            subtitle={
                                data.summary.gender_is_balanced
                                    ? t('admin.memberAnalytics.summary.balanced')
                                    : t('admin.memberAnalytics.summary.imbalanced')
                            }
                            icon={Scale}
                            iconClassName="text-pink-600 bg-pink-50"
                        />
                        <AdminStatCard
                            title={t('admin.memberAnalytics.summary.onboardingRate')}
                            value={`${data.summary.onboarding_completion_rate}%`}
                            icon={UserCheck}
                            iconClassName="text-emerald-600 bg-emerald-500/15"
                        />
                        <AdminStatCard
                            title={t('admin.memberAnalytics.summary.stickiness')}
                            value={`${data.summary.stickiness}%`}
                            subtitle={`DAU ${data.summary.dau} · WAU ${data.summary.wau} · MAU ${data.summary.mau}`}
                            icon={Activity}
                            iconClassName="text-violet-600 bg-violet-50"
                        />
                        <AdminStatCard
                            title={t('admin.memberAnalytics.summary.verified')}
                            value={`${data.summary.verified_percent}%`}
                            icon={ShieldCheck}
                            iconClassName="text-teal-600 bg-teal-50"
                        />
                        <AdminStatCard
                            title={t('admin.memberAnalytics.summary.matchRate')}
                            value={`${data.summary.match_rate}%`}
                            icon={HeartHandshake}
                            iconClassName="text-rose-600 bg-rose-50"
                        />
                        <AdminStatCard
                            title={t('admin.memberAnalytics.summary.payerConversion')}
                            value={`${data.summary.payer_conversion}%`}
                            icon={Wallet}
                            iconClassName="text-amber-600 bg-amber-50"
                        />
                        <AdminStatCard
                            title={t('admin.memberAnalytics.summary.retention7d')}
                            value={`${data.summary.retention_7d}%`}
                            icon={Percent}
                            iconClassName="text-indigo-600 bg-indigo-50"
                        />
                    </div>

                    {/* Demographics */}
                    <AnalyticsSection
                        title={t('admin.memberAnalytics.sections.demographics')}
                        description={t('admin.memberAnalytics.sections.demographicsDesc')}
                        helpKey="demographics"
                    >
                        <div className="grid gap-5 lg:grid-cols-2">
                            <AnalyticsPanel title={t('admin.memberAnalytics.demographics.gender')}>
                                <div className="grid gap-5 sm:grid-cols-2">
                                    <AnalyticsMetricList
                                        showBar
                                        items={data.demographics.gender.map((g) => ({
                                            key: g.key,
                                            label: label('gender', g.key),
                                            value: g.count,
                                            percent: g.percent,
                                            color: GENDER_COLORS[g.key],
                                        }))}
                                    />
                                    <AnalyticsDonutChart
                                        height={200}
                                        centerLabel={t('admin.memberAnalytics.demographics.balance')}
                                        centerValue={`${data.demographics.gender_balance_score}%`}
                                        data={data.demographics.gender.map((g) => ({
                                            key: g.key,
                                            name: label('gender', g.key),
                                            value: g.count,
                                            color: GENDER_COLORS[g.key],
                                        }))}
                                    />
                                </div>
                            </AnalyticsPanel>

                            <AnalyticsPanel title={t('admin.memberAnalytics.demographics.age')}>
                                <div className="mb-4 flex flex-wrap gap-3">
                                    <div className="rounded-lg bg-background/70 px-4 py-2.5">
                                        <p className="text-xs text-muted-foreground">
                                            {t('admin.memberAnalytics.demographics.avg')}
                                        </p>
                                        <p className="text-xl font-bold tabular-nums text-foreground">
                                            {data.demographics.avg_age ?? '—'}
                                        </p>
                                    </div>
                                    <div className="rounded-lg bg-background/70 px-4 py-2.5">
                                        <p className="text-xs text-muted-foreground">
                                            {t('admin.memberAnalytics.demographics.median')}
                                        </p>
                                        <p className="text-xl font-bold tabular-nums text-foreground">
                                            {data.demographics.median_age ?? '—'}
                                        </p>
                                    </div>
                                </div>
                                <AnalyticsBarChart
                                    data={data.demographics.age_buckets.map((b) => ({
                                        key: b.key,
                                        name: label('ageBucket', b.key),
                                        value: b.count,
                                    }))}
                                    color={CHART_COLORS.accent}
                                />
                            </AnalyticsPanel>

                            <AnalyticsPanel
                                title={t('admin.memberAnalytics.demographics.genderByAge')}
                                className="lg:col-span-2"
                            >
                                <AnalyticsBarChart
                                    data={data.demographics.gender_by_age_bucket.map((row) => ({
                                        key: row.key,
                                        name: label('ageBucket', row.key),
                                        value: 0,
                                        Male: row.Male,
                                        Female: row.Female,
                                        Other: row.Other,
                                        Unknown: row.Unknown,
                                    }))}
                                    stackedKeys={[
                                        { key: 'Male', name: label('gender', 'Male'), color: GENDER_COLORS.Male },
                                        { key: 'Female', name: label('gender', 'Female'), color: GENDER_COLORS.Female },
                                        { key: 'Other', name: label('gender', 'Other'), color: GENDER_COLORS.Other },
                                        { key: 'Unknown', name: label('gender', 'Unknown'), color: GENDER_COLORS.Unknown },
                                    ]}
                                />
                            </AnalyticsPanel>

                            <AnalyticsPanel title={t('admin.memberAnalytics.demographics.provinces')}>
                                <AnalyticsStatBars
                                    items={data.demographics.top_provinces.map((p) => ({
                                        key: p.key,
                                        label: p.key,
                                        value: p.count,
                                        color: CHART_COLORS.primary,
                                    }))}
                                />
                            </AnalyticsPanel>

                            <AnalyticsPanel title={t('admin.memberAnalytics.demographics.cities')}>
                                <AnalyticsStatBars
                                    items={data.demographics.top_cities.map((c) => ({
                                        key: c.key,
                                        label: c.key,
                                        value: c.count,
                                        color: CHART_COLORS.secondary,
                                    }))}
                                />
                            </AnalyticsPanel>
                        </div>
                    </AnalyticsSection>

                    {/* Onboarding */}
                    <AnalyticsSection
                        title={t('admin.memberAnalytics.sections.onboarding')}
                        description={t('admin.memberAnalytics.sections.onboardingDesc')}
                        helpKey="onboarding"
                    >
                        <div className="mb-5 grid gap-3 sm:grid-cols-2">
                            {[
                                {
                                    label: t('admin.memberAnalytics.onboarding.startToComplete'),
                                    value: `${data.onboarding_funnel.conversion_rates.start_to_complete}%`,
                                },
                                {
                                    label: t('admin.memberAnalytics.onboarding.signupToComplete'),
                                    value: `${data.onboarding_funnel.conversion_rates.signup_to_complete}%`,
                                },
                            ].map((stat) => (
                                <div
                                    key={stat.label}
                                    className="rounded-xl border border-border/50 bg-muted/30 px-4 py-3"
                                >
                                    <p className="text-xs text-muted-foreground">{stat.label}</p>
                                    <p className="mt-1 text-2xl font-bold tabular-nums text-foreground">
                                        {stat.value}
                                    </p>
                                </div>
                            ))}
                        </div>

                        <div className="grid gap-5 lg:grid-cols-5">
                            <AnalyticsPanel
                                title={t('admin.memberAnalytics.sections.onboarding')}
                                className="lg:col-span-2"
                            >
                                <AnalyticsStepList
                                    items={data.onboarding_funnel.steps.map((s) => ({
                                        key: s.key,
                                        label: label('funnel', s.key),
                                        count: s.count,
                                        percent: s.percent_of_total,
                                    }))}
                                />
                            </AnalyticsPanel>
                            <AnalyticsPanel className="lg:col-span-3">
                                <AnalyticsFunnelChart
                                    hideLabels
                                    data={data.onboarding_funnel.steps.map((s) => ({
                                        key: s.key,
                                        name: label('funnel', s.key),
                                        count: s.count,
                                        percent_of_total: s.percent_of_total,
                                        percent_of_previous: s.percent_of_previous,
                                    }))}
                                />
                            </AnalyticsPanel>
                        </div>
                    </AnalyticsSection>

                    {/* Profile completeness */}
                    <AnalyticsSection
                        title={t('admin.memberAnalytics.sections.profile')}
                        description={t('admin.memberAnalytics.sections.profileDesc')}
                        helpKey="profile"
                    >
                        <div className="grid gap-5 lg:grid-cols-3">
                            <AnalyticsPanel title={t('admin.memberAnalytics.profile.score')}>
                                <div className="mb-4 flex gap-3">
                                    <div className="rounded-lg bg-background/70 px-3 py-2">
                                        <p className="text-xs text-muted-foreground">
                                            {t('admin.memberAnalytics.demographics.avg')}
                                        </p>
                                        <p className="text-lg font-bold tabular-nums">
                                            {data.profile_completeness.avg_score}
                                        </p>
                                    </div>
                                    <div className="rounded-lg bg-background/70 px-3 py-2">
                                        <p className="text-xs text-muted-foreground">
                                            {t('admin.memberAnalytics.demographics.median')}
                                        </p>
                                        <p className="text-lg font-bold tabular-nums">
                                            {data.profile_completeness.median_score}
                                        </p>
                                    </div>
                                </div>
                                <AnalyticsBarChart
                                    color={CHART_COLORS.accent}
                                    data={data.profile_completeness.score_buckets.map((b) => ({
                                        key: b.key,
                                        name: b.key,
                                        value: b.count,
                                    }))}
                                />
                            </AnalyticsPanel>

                            <AnalyticsPanel title={t('admin.memberAnalytics.profile.hasPhoto')}>
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <AnalyticsMetricList
                                        compact
                                        items={[
                                            {
                                                key: 'yes',
                                                label: t('admin.memberAnalytics.common.yes'),
                                                value: data.profile_completeness.has_primary_photo.count,
                                                percent: data.profile_completeness.has_primary_photo.percent,
                                                color: CHART_COLORS.secondary,
                                            },
                                            {
                                                key: 'no',
                                                label: t('admin.memberAnalytics.common.no'),
                                                value: Math.max(
                                                    0,
                                                    data.summary.total_active_members -
                                                        data.profile_completeness.has_primary_photo.count,
                                                ),
                                                color: CHART_COLORS.muted,
                                            },
                                        ]}
                                    />
                                    <AnalyticsDonutChart
                                        height={180}
                                        centerValue={`${data.profile_completeness.has_primary_photo.percent}%`}
                                        data={[
                                            {
                                                key: 'yes',
                                                name: t('admin.memberAnalytics.common.yes'),
                                                value: data.profile_completeness.has_primary_photo.count,
                                                color: CHART_COLORS.secondary,
                                            },
                                            {
                                                key: 'no',
                                                name: t('admin.memberAnalytics.common.no'),
                                                value: Math.max(
                                                    0,
                                                    data.summary.total_active_members -
                                                        data.profile_completeness.has_primary_photo.count,
                                                ),
                                                color: '#e4e4e7',
                                            },
                                        ]}
                                    />
                                </div>
                            </AnalyticsPanel>

                            <AnalyticsPanel title={t('admin.memberAnalytics.profile.hasBio')}>
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <AnalyticsMetricList
                                        compact
                                        items={[
                                            {
                                                key: 'yes',
                                                label: t('admin.memberAnalytics.common.yes'),
                                                value: data.profile_completeness.has_bio.count,
                                                percent: data.profile_completeness.has_bio.percent,
                                                color: CHART_COLORS.primary,
                                            },
                                            {
                                                key: 'no',
                                                label: t('admin.memberAnalytics.common.no'),
                                                value: Math.max(
                                                    0,
                                                    data.summary.total_active_members -
                                                        data.profile_completeness.has_bio.count,
                                                ),
                                                color: CHART_COLORS.muted,
                                            },
                                        ]}
                                    />
                                    <AnalyticsDonutChart
                                        height={180}
                                        centerValue={`${data.profile_completeness.has_bio.percent}%`}
                                        data={[
                                            {
                                                key: 'yes',
                                                name: t('admin.memberAnalytics.common.yes'),
                                                value: data.profile_completeness.has_bio.count,
                                                color: CHART_COLORS.primary,
                                            },
                                            {
                                                key: 'no',
                                                name: t('admin.memberAnalytics.common.no'),
                                                value: Math.max(
                                                    0,
                                                    data.summary.total_active_members -
                                                        data.profile_completeness.has_bio.count,
                                                ),
                                                color: '#e4e4e7',
                                            },
                                        ]}
                                    />
                                </div>
                            </AnalyticsPanel>

                            <AnalyticsPanel
                                title={t('admin.memberAnalytics.profile.tagCoverage')}
                                className="lg:col-span-3"
                            >
                                <AnalyticsTagHeatmap
                                    matrix={data.profile_completeness.tag_coverage_matrix}
                                    selfLabel={t('admin.memberAnalytics.profile.self')}
                                    desiredLabel={t('admin.memberAnalytics.profile.desired')}
                                    tagTypeLabel={(type) => label('tagType', type)}
                                />
                                <p className="mt-3 text-xs text-muted-foreground">
                                    {t('admin.memberAnalytics.profile.hidden', {
                                        count: data.profile_completeness.profile_hidden.count,
                                        percent: data.profile_completeness.profile_hidden.percent,
                                    })}
                                </p>
                            </AnalyticsPanel>
                        </div>
                    </AnalyticsSection>

                    {/* Engagement */}
                    <AnalyticsSection
                        title={t('admin.memberAnalytics.sections.engagement')}
                        description={t('admin.memberAnalytics.sections.engagementDesc')}
                        helpKey="engagement"
                    >
                        <div className="grid gap-5 lg:grid-cols-2">
                            <AnalyticsPanel title={t('admin.memberAnalytics.engagement.activity')}>
                                <div className="grid gap-5 sm:grid-cols-2">
                                    <AnalyticsMetricList
                                        showBar
                                        items={[
                                            {
                                                key: '7d',
                                                label: t('admin.memberAnalytics.engagement.active7d'),
                                                value: data.engagement.active_7d.count,
                                                percent: data.engagement.active_7d.percent,
                                                color: CHART_COLORS.secondary,
                                            },
                                            {
                                                key: '30d',
                                                label: t('admin.memberAnalytics.engagement.active30dOnly'),
                                                value: Math.max(
                                                    0,
                                                    data.engagement.active_30d.count -
                                                        data.engagement.active_7d.count,
                                                ),
                                                color: CHART_COLORS.primary,
                                            },
                                            {
                                                key: 'inactive',
                                                label: t('admin.memberAnalytics.engagement.inactive30d'),
                                                value: data.engagement.inactive_30d_plus.count,
                                                percent: data.engagement.inactive_30d_plus.percent,
                                                color: CHART_COLORS.muted,
                                            },
                                        ]}
                                    />
                                    <AnalyticsDonutChart
                                        height={200}
                                        data={[
                                            {
                                                key: '7d',
                                                name: t('admin.memberAnalytics.engagement.active7d'),
                                                value: data.engagement.active_7d.count,
                                                color: CHART_COLORS.secondary,
                                            },
                                            {
                                                key: '30d',
                                                name: t('admin.memberAnalytics.engagement.active30dOnly'),
                                                value: Math.max(
                                                    0,
                                                    data.engagement.active_30d.count -
                                                        data.engagement.active_7d.count,
                                                ),
                                                color: CHART_COLORS.primary,
                                            },
                                            {
                                                key: 'inactive',
                                                name: t('admin.memberAnalytics.engagement.inactive30d'),
                                                value: data.engagement.inactive_30d_plus.count,
                                                color: CHART_COLORS.muted,
                                            },
                                        ]}
                                    />
                                </div>
                                <p className="mt-4 text-xs text-muted-foreground">
                                    {t('admin.memberAnalytics.engagement.averages', {
                                        sessions: data.engagement.avg_sessions_per_user,
                                        messages: data.engagement.avg_messages_sent,
                                    })}
                                </p>
                            </AnalyticsPanel>

                            <AnalyticsPanel title={t('admin.memberAnalytics.engagement.signupTrend')}>
                                <AnalyticsAreaChart
                                    color={CHART_COLORS.primary}
                                    data={data.engagement.signup_trend}
                                />
                            </AnalyticsPanel>
                        </div>
                    </AnalyticsSection>

                    {/* Hourly activity */}
                    <AnalyticsSection
                        title={t('admin.memberAnalytics.sections.hourlyActivity')}
                        description={t('admin.memberAnalytics.sections.hourlyActivityDesc')}
                        helpKey="hourlyActivity"
                    >
                        <div className="mb-4 flex flex-wrap gap-2">
                            {(
                                [
                                    ['today', 'windowToday'],
                                    ['last_7d', 'window7d'],
                                    ['last_30d', 'window30d'],
                                ] as const
                            ).map(([key, labelKey]) => (
                                <Button
                                    key={key}
                                    size="sm"
                                    variant={hourlyWindow === key ? 'default' : 'outline'}
                                    onClick={() => setHourlyWindow(key)}
                                >
                                    {t(`admin.memberAnalytics.hourly.${labelKey}`)}
                                </Button>
                            ))}
                        </div>
                        {(() => {
                            const windowData = data.hourly_activity.windows[hourlyWindow];
                            const dowLabels = [
                                t('admin.memberAnalytics.hourly.dow.sun'),
                                t('admin.memberAnalytics.hourly.dow.mon'),
                                t('admin.memberAnalytics.hourly.dow.tue'),
                                t('admin.memberAnalytics.hourly.dow.wed'),
                                t('admin.memberAnalytics.hourly.dow.thu'),
                                t('admin.memberAnalytics.hourly.dow.fri'),
                                t('admin.memberAnalytics.hourly.dow.sat'),
                            ];

                            return (
                                <div className="grid gap-5">
                                    <div className="grid gap-3 sm:grid-cols-3">
                                        <div className="rounded-xl border border-border/50 bg-muted/30 px-4 py-3">
                                            <p className="text-xs text-muted-foreground">
                                                {t('admin.memberAnalytics.hourly.peakHour')}
                                            </p>
                                            <p className="mt-1 text-2xl font-bold tabular-nums">
                                                {windowData.peak_hour}:00
                                            </p>
                                        </div>
                                        <div className="rounded-xl border border-border/50 bg-muted/30 px-4 py-3">
                                            <p className="text-xs text-muted-foreground">
                                                {t('admin.memberAnalytics.hourly.peakEngagers')}
                                            </p>
                                            <p className="mt-1 text-2xl font-bold tabular-nums">
                                                {windowData.peak_engagers}
                                            </p>
                                        </div>
                                        <div className="rounded-xl border border-border/50 bg-muted/30 px-4 py-3">
                                            <p className="text-xs text-muted-foreground">
                                                {t('admin.memberAnalytics.hourly.timezone')}
                                            </p>
                                            <p className="mt-1 text-lg font-semibold">
                                                {data.hourly_activity.timezone}
                                            </p>
                                        </div>
                                    </div>

                                    <AnalyticsPanel title={t('admin.memberAnalytics.hourly.engagersByHour')}>
                                        <AnalyticsBarChart
                                            height={280}
                                            data={windowData.by_hour.map((row) => ({
                                                key: String(row.hour),
                                                name: `${row.hour}`,
                                                value: row.engagers,
                                                Male: row.Male,
                                                Female: row.Female,
                                            }))}
                                            stackedKeys={[
                                                {
                                                    key: 'Male',
                                                    name: label('gender', 'Male'),
                                                    color: GENDER_COLORS.Male,
                                                },
                                                {
                                                    key: 'Female',
                                                    name: label('gender', 'Female'),
                                                    color: GENDER_COLORS.Female,
                                                },
                                            ]}
                                        />
                                        <p className="mt-2 text-xs text-muted-foreground">
                                            {t('admin.memberAnalytics.hourly.engagerNote')}
                                        </p>
                                    </AnalyticsPanel>

                                    <AnalyticsPanel title={t('admin.memberAnalytics.hourly.volumeByHour')}>
                                        <AnalyticsBarChart
                                            height={240}
                                            data={windowData.by_hour.map((row) => ({
                                                key: String(row.hour),
                                                name: `${row.hour}`,
                                                value: 0,
                                                messages: row.messages,
                                                likes: row.likes,
                                                matches: row.matches,
                                                chat_starts: row.chat_starts,
                                            }))}
                                            stackedKeys={[
                                                {
                                                    key: 'messages',
                                                    name: t('admin.memberAnalytics.hourly.messages'),
                                                    color: CHART_COLORS.primary,
                                                },
                                                {
                                                    key: 'likes',
                                                    name: t('admin.memberAnalytics.hourly.likes'),
                                                    color: CHART_COLORS.warm,
                                                },
                                                {
                                                    key: 'matches',
                                                    name: t('admin.memberAnalytics.hourly.matches'),
                                                    color: CHART_COLORS.secondary,
                                                },
                                                {
                                                    key: 'chat_starts',
                                                    name: t('admin.memberAnalytics.hourly.chatStarts'),
                                                    color: CHART_COLORS.accent,
                                                },
                                            ]}
                                        />
                                    </AnalyticsPanel>

                                    {windowData.dow_hour_heatmap.length > 0 && (
                                        <AnalyticsPanel title={t('admin.memberAnalytics.hourly.dowHeatmap')}>
                                            <AnalyticsDowHourHeatmap
                                                cells={windowData.dow_hour_heatmap}
                                                dowLabels={dowLabels}
                                            />
                                        </AnalyticsPanel>
                                    )}
                                </div>
                            );
                        })()}
                    </AnalyticsSection>

                    {/* Retention */}
                    <AnalyticsSection
                        title={t('admin.memberAnalytics.sections.retention')}
                        description={t('admin.memberAnalytics.sections.retentionDesc')}
                        helpKey="retention"
                    >
                        <div className="mb-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                            {[
                                {
                                    label: t('admin.memberAnalytics.retention.d1'),
                                    value: `${data.retention.classic.d1_percent}%`,
                                },
                                {
                                    label: t('admin.memberAnalytics.retention.d3'),
                                    value: `${data.retention.classic.d3_percent}%`,
                                },
                                {
                                    label: t('admin.memberAnalytics.retention.d7'),
                                    value: `${data.retention.classic.d7_percent}%`,
                                },
                                {
                                    label: t('admin.memberAnalytics.retention.reactivation'),
                                    value: `${data.retention.reactivation_rate_7d}%`,
                                },
                            ].map((stat) => (
                                <div
                                    key={stat.label}
                                    className="rounded-xl border border-border/50 bg-muted/30 px-4 py-3"
                                >
                                    <p className="text-xs text-muted-foreground">{stat.label}</p>
                                    <p className="mt-1 text-2xl font-bold tabular-nums text-foreground">
                                        {stat.value}
                                    </p>
                                </div>
                            ))}
                        </div>
                        <p className="mb-4 text-xs text-muted-foreground">
                            {t('admin.memberAnalytics.retention.churnRisk', {
                                count: data.retention.churn_risk_count,
                            })}
                        </p>
                        <AnalyticsHeatmapTable
                            weeks={data.retention.weeks}
                            cohorts={data.retention.cohorts}
                            sizeLabel={t('admin.memberAnalytics.retention.size')}
                            weekLabel={(w) => t('admin.memberAnalytics.retention.week', { week: w })}
                        />
                    </AnalyticsSection>

                    {/* Social funnel */}
                    <AnalyticsSection
                        title={t('admin.memberAnalytics.sections.socialFunnel')}
                        description={t('admin.memberAnalytics.sections.socialFunnelDesc')}
                        helpKey="socialFunnel"
                    >
                        <div className="mb-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                            {[
                                {
                                    label: t('admin.memberAnalytics.socialFunnel.likeRate'),
                                    value: `${data.social_funnel.like_rate}%`,
                                },
                                {
                                    label: t('admin.memberAnalytics.socialFunnel.likeToMatch'),
                                    value: `${data.social_funnel.like_to_match_percent}%`,
                                },
                                {
                                    label: t('admin.memberAnalytics.socialFunnel.matchToMessage'),
                                    value: `${data.social_funnel.match_to_first_message_percent}%`,
                                },
                                {
                                    label: t('admin.memberAnalytics.socialFunnel.medianDepth'),
                                    value:
                                        data.social_funnel.median_messages_per_thread == null
                                            ? '—'
                                            : String(data.social_funnel.median_messages_per_thread),
                                },
                            ].map((stat) => (
                                <div
                                    key={stat.label}
                                    className="rounded-xl border border-border/50 bg-muted/30 px-4 py-3"
                                >
                                    <p className="text-xs text-muted-foreground">{stat.label}</p>
                                    <p className="mt-1 text-2xl font-bold tabular-nums">{stat.value}</p>
                                </div>
                            ))}
                        </div>
                        <AnalyticsPanel title={t('admin.memberAnalytics.socialFunnel.funnelTitle')}>
                            <AnalyticsFunnelChart
                                data={[
                                    {
                                        key: 'likes',
                                        name: t('admin.memberAnalytics.socialFunnel.likes'),
                                        count: data.social_funnel.likes,
                                        percent_of_total: 100,
                                        percent_of_previous: 100,
                                    },
                                    {
                                        key: 'matched',
                                        name: t('admin.memberAnalytics.socialFunnel.matchedLikes'),
                                        count: data.social_funnel.matched_likes,
                                        percent_of_total: data.social_funnel.like_to_match_percent,
                                        percent_of_previous: data.social_funnel.like_to_match_percent,
                                    },
                                    {
                                        key: 'messaged',
                                        name: t('admin.memberAnalytics.socialFunnel.withMessage'),
                                        count: data.social_funnel.matches_with_message,
                                        percent_of_total: data.social_funnel.match_to_first_message_percent,
                                        percent_of_previous:
                                            data.social_funnel.match_to_first_message_percent,
                                    },
                                ]}
                            />
                            <p className="mt-3 text-xs text-muted-foreground">
                                {t('admin.memberAnalytics.socialFunnel.replyLatency', {
                                    seconds:
                                        data.social_funnel.reply_latency_p50_seconds == null
                                            ? '—'
                                            : data.social_funnel.reply_latency_p50_seconds,
                                })}
                            </p>
                        </AnalyticsPanel>
                    </AnalyticsSection>

                    {/* Time to value */}
                    <AnalyticsSection
                        title={t('admin.memberAnalytics.sections.timeToValue')}
                        description={t('admin.memberAnalytics.sections.timeToValueDesc')}
                        helpKey="timeToValue"
                    >
                        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                            {[
                                {
                                    label: t('admin.memberAnalytics.timeToValue.ttfm'),
                                    value:
                                        data.time_to_value.ttfm_median_hours == null
                                            ? '—'
                                            : `${data.time_to_value.ttfm_median_hours}h`,
                                },
                                {
                                    label: t('admin.memberAnalytics.timeToValue.ttfMatch'),
                                    value:
                                        data.time_to_value.ttf_match_median_hours == null
                                            ? '—'
                                            : `${data.time_to_value.ttf_match_median_hours}h`,
                                },
                                {
                                    label: t('admin.memberAnalytics.timeToValue.day0'),
                                    value: `${data.time_to_value.day0_activation_percent}%`,
                                },
                                {
                                    label: t('admin.memberAnalytics.timeToValue.cohort'),
                                    value: String(data.time_to_value.cohort_size),
                                },
                            ].map((stat) => (
                                <div
                                    key={stat.label}
                                    className="rounded-xl border border-border/50 bg-muted/30 px-4 py-3"
                                >
                                    <p className="text-xs text-muted-foreground">{stat.label}</p>
                                    <p className="mt-1 text-2xl font-bold tabular-nums">{stat.value}</p>
                                </div>
                            ))}
                        </div>
                    </AnalyticsSection>

                    {/* Market health */}
                    <AnalyticsSection
                        title={t('admin.memberAnalytics.sections.marketHealth')}
                        description={t('admin.memberAnalytics.sections.marketHealthDesc')}
                        helpKey="marketHealth"
                    >
                        <div className="mb-5 grid gap-3 sm:grid-cols-3">
                            <div className="rounded-xl border border-border/50 bg-muted/30 px-4 py-3">
                                <p className="text-xs text-muted-foreground">
                                    {t('admin.memberAnalytics.marketHealth.freshSupply')}
                                </p>
                                <p className="mt-1 text-2xl font-bold tabular-nums">
                                    {data.market_health.fresh_supply_percent}%
                                </p>
                            </div>
                            <div className="rounded-xl border border-border/50 bg-muted/30 px-4 py-3">
                                <p className="text-xs text-muted-foreground">
                                    {t('admin.memberAnalytics.marketHealth.outboundMale')}
                                </p>
                                <p className="mt-1 text-2xl font-bold tabular-nums">
                                    {data.market_health.outbound_pressure.Male.per_active}
                                </p>
                            </div>
                            <div className="rounded-xl border border-border/50 bg-muted/30 px-4 py-3">
                                <p className="text-xs text-muted-foreground">
                                    {t('admin.memberAnalytics.marketHealth.outboundFemale')}
                                </p>
                                <p className="mt-1 text-2xl font-bold tabular-nums">
                                    {data.market_health.outbound_pressure.Female.per_active}
                                </p>
                            </div>
                        </div>
                        <div className="grid gap-5 lg:grid-cols-2">
                            <AnalyticsPanel title={t('admin.memberAnalytics.marketHealth.gapByHour')}>
                                <AnalyticsBarChart
                                    height={240}
                                    color={CHART_COLORS.warm}
                                    data={data.market_health.gender_engagement_gap_by_hour.map((row) => ({
                                        key: String(row.hour),
                                        name: `${row.hour}`,
                                        value: row.gap,
                                    }))}
                                />
                            </AnalyticsPanel>
                            <AnalyticsPanel title={t('admin.memberAnalytics.marketHealth.acceptance')}>
                                <AnalyticsMetricList
                                    showBar
                                    items={data.market_health.request_acceptance_by_sender_gender.map(
                                        (row) => ({
                                            key: row.key,
                                            label: label('gender', row.key),
                                            value: row.acceptance_rate,
                                            percent: row.acceptance_rate,
                                            color: GENDER_COLORS[row.key] ?? CHART_COLORS.muted,
                                        }),
                                    )}
                                />
                            </AnalyticsPanel>
                        </div>
                    </AnalyticsSection>

                    {/* Engagement tiers */}
                    <AnalyticsSection
                        title={t('admin.memberAnalytics.sections.engagementTiers')}
                        description={t('admin.memberAnalytics.sections.engagementTiersDesc')}
                        helpKey="engagementTiers"
                    >
                        <div className="grid gap-5 lg:grid-cols-2">
                            <AnalyticsPanel title={t('admin.memberAnalytics.engagementTiers.distribution')}>
                                <AnalyticsDonutChart
                                    height={220}
                                    centerLabel={t('admin.memberAnalytics.engagementTiers.top10')}
                                    centerValue={`${data.engagement_tiers.messages_from_top_10_percent}%`}
                                    data={data.engagement_tiers.tiers.map((tier, i) => ({
                                        key: tier.key,
                                        name: label('tier', tier.key),
                                        value: tier.count,
                                        color: [
                                            CHART_COLORS.muted,
                                            CHART_COLORS.primary,
                                            CHART_COLORS.secondary,
                                            CHART_COLORS.warm,
                                        ][i] ?? CHART_COLORS.accent,
                                    }))}
                                />
                            </AnalyticsPanel>
                            <AnalyticsPanel title={t('admin.memberAnalytics.engagementTiers.breakdown')}>
                                <AnalyticsMetricList
                                    showBar
                                    items={data.engagement_tiers.tiers.map((tier, i) => ({
                                        key: tier.key,
                                        label: label('tier', tier.key),
                                        value: tier.count,
                                        percent: tier.percent,
                                        color: [
                                            CHART_COLORS.muted,
                                            CHART_COLORS.primary,
                                            CHART_COLORS.secondary,
                                            CHART_COLORS.warm,
                                        ][i],
                                    }))}
                                />
                            </AnalyticsPanel>
                        </div>
                    </AnalyticsSection>

                    {/* Social interactions */}
                    <AnalyticsSection
                        title={t('admin.memberAnalytics.sections.social')}
                        description={t('admin.memberAnalytics.sections.socialDesc')}
                        helpKey="social"
                    >
                        <div className="mb-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                            {[
                                {
                                    label: t('admin.memberAnalytics.social.activeChatsToday'),
                                    value: data.social_interactions.summary.active_chats_today,
                                },
                                {
                                    label: t('admin.memberAnalytics.social.messagesToday'),
                                    value: data.social_interactions.summary.messages_today,
                                },
                                {
                                    label: t('admin.memberAnalytics.social.chatRequestsToday'),
                                    value: data.social_interactions.summary.chat_requests_today,
                                },
                                {
                                    label: t('admin.memberAnalytics.social.directMessagesToday'),
                                    value: data.social_interactions.summary.direct_messages_today,
                                },
                            ].map((stat) => (
                                <div
                                    key={stat.label}
                                    className="rounded-xl border border-border/50 bg-muted/30 px-4 py-3"
                                >
                                    <p className="text-xs text-muted-foreground">{stat.label}</p>
                                    <p className="mt-1 text-2xl font-bold tabular-nums text-foreground">
                                        {stat.value.toLocaleString()}
                                    </p>
                                </div>
                            ))}
                        </div>

                        <div className="grid gap-5 lg:grid-cols-3">
                            <AnalyticsPanel title={t('admin.memberAnalytics.social.chatRequests')}>
                                <AnalyticsMetricList
                                    compact
                                    items={[
                                        {
                                            key: 'today',
                                            label: t('admin.memberAnalytics.social.windowToday'),
                                            value: data.social_interactions.chat_requests.today.sent,
                                            color: CHART_COLORS.primary,
                                        },
                                        {
                                            key: '7d',
                                            label: t('admin.memberAnalytics.social.window7d'),
                                            value: data.social_interactions.chat_requests.last_7d.sent,
                                            color: CHART_COLORS.secondary,
                                        },
                                        {
                                            key: 'all',
                                            label: t('admin.memberAnalytics.social.windowAll'),
                                            value: data.social_interactions.chat_requests.all_time.sent,
                                            color: CHART_COLORS.accent,
                                        },
                                    ]}
                                />
                                <p className="mt-3 text-xs text-muted-foreground">
                                    {t('admin.memberAnalytics.social.acceptanceRate', {
                                        rate: data.social_interactions.chat_requests.all_time.acceptance_rate,
                                    })}
                                </p>
                                <div className="mt-4">
                                    <AnalyticsStatBars
                                        items={data.social_interactions.chat_requests.all_time.by_status.map(
                                            (s) => ({
                                                key: s.key,
                                                label: label('requestStatus', s.key),
                                                value: s.count,
                                                color: CHART_COLORS.warm,
                                            }),
                                        )}
                                    />
                                </div>
                            </AnalyticsPanel>

                            <AnalyticsPanel title={t('admin.memberAnalytics.social.directChats')}>
                                <AnalyticsMetricList
                                    compact
                                    items={[
                                        {
                                            key: 'threads_today',
                                            label: t('admin.memberAnalytics.social.newThreadsToday'),
                                            value: data.social_interactions.direct_chats.today.new_threads,
                                            color: CHART_COLORS.primary,
                                        },
                                        {
                                            key: 'msgs_today',
                                            label: t('admin.memberAnalytics.social.dmMessagesToday'),
                                            value: data.social_interactions.direct_chats.today.messages_sent,
                                            color: CHART_COLORS.secondary,
                                        },
                                        {
                                            key: 'active_7d',
                                            label: t('admin.memberAnalytics.social.activeThreads7d'),
                                            value: data.social_interactions.direct_chats.all_time.active_threads_7d,
                                            color: CHART_COLORS.accent,
                                        },
                                        {
                                            key: 'threads_all',
                                            label: t('admin.memberAnalytics.social.newThreadsAll'),
                                            value: data.social_interactions.direct_chats.all_time.new_threads,
                                            color: CHART_COLORS.warm,
                                        },
                                    ]}
                                />
                            </AnalyticsPanel>

                            <AnalyticsPanel title={t('admin.memberAnalytics.social.postOnboarding')}>
                                <AnalyticsMetricList
                                    compact
                                    items={[
                                        {
                                            key: 'request',
                                            label: t('admin.memberAnalytics.social.sentChatRequest'),
                                            value: data.social_interactions.post_onboarding.sent_chat_request_count,
                                            percent: data.social_interactions.post_onboarding.sent_chat_request_percent,
                                            color: CHART_COLORS.primary,
                                        },
                                        {
                                            key: 'dm',
                                            label: t('admin.memberAnalytics.social.openedDirectChat'),
                                            value: data.social_interactions.post_onboarding.opened_direct_chat_count,
                                            percent: data.social_interactions.post_onboarding.opened_direct_chat_percent,
                                            color: CHART_COLORS.secondary,
                                        },
                                        {
                                            key: 'msg',
                                            label: t('admin.memberAnalytics.social.sentMessage'),
                                            value: data.social_interactions.post_onboarding.sent_message_count,
                                            percent: data.social_interactions.post_onboarding.sent_message_percent,
                                            color: CHART_COLORS.accent,
                                        },
                                    ]}
                                />
                                <p className="mt-3 text-xs text-muted-foreground">
                                    {t('admin.memberAnalytics.social.postOnboardingBase', {
                                        count: data.social_interactions.post_onboarding.completed_count,
                                    })}
                                </p>
                            </AnalyticsPanel>
                        </div>
                    </AnalyticsSection>

                    {/* Monetization */}
                    <AnalyticsSection
                        title={t('admin.memberAnalytics.sections.monetization')}
                        description={t('admin.memberAnalytics.sections.monetizationDesc')}
                        helpKey="monetization"
                    >
                        <div className="grid gap-5 lg:grid-cols-2">
                            <AnalyticsPanel title={t('admin.memberAnalytics.monetization.payers')}>
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <AnalyticsMetricList
                                        compact
                                        items={[
                                            {
                                                key: 'payers',
                                                label: t('admin.memberAnalytics.monetization.payers'),
                                                value: data.monetization.payers_count,
                                                percent: data.monetization.payer_conversion_percent,
                                                color: CHART_COLORS.warm,
                                            },
                                            {
                                                key: 'non',
                                                label: t('admin.memberAnalytics.monetization.nonPayers'),
                                                value: Math.max(
                                                    0,
                                                    data.summary.total_active_members -
                                                        data.monetization.payers_count,
                                                ),
                                                color: CHART_COLORS.muted,
                                            },
                                        ]}
                                    />
                                    <AnalyticsDonutChart
                                        height={200}
                                        centerValue={`${data.monetization.payer_conversion_percent}%`}
                                        data={[
                                            {
                                                key: 'payers',
                                                name: t('admin.memberAnalytics.monetization.payers'),
                                                value: data.monetization.payers_count,
                                                color: CHART_COLORS.warm,
                                            },
                                            {
                                                key: 'non',
                                                name: t('admin.memberAnalytics.monetization.nonPayers'),
                                                value: Math.max(
                                                    0,
                                                    data.summary.total_active_members -
                                                        data.monetization.payers_count,
                                                ),
                                                color: '#e4e4e7',
                                            },
                                        ]}
                                    />
                                </div>
                                <p className="mt-3 text-xs text-muted-foreground">
                                    {t('admin.memberAnalytics.monetization.quotaAvg', {
                                        used: data.monetization.users_with_quota_usage ?? 0,
                                    })}
                                </p>
                            </AnalyticsPanel>

                            <AnalyticsPanel title={t('admin.memberAnalytics.monetization.spendReasons')}>
                                <AnalyticsStatBars
                                    items={(data.monetization.quota_by_feature ?? data.monetization.spend_by_reason ?? [])
                                        .slice(0, 10)
                                        .map((s) => ({
                                            key: s.key,
                                            label: t(`planFeature.${s.key}`, s.key),
                                            value: s.count,
                                            color: CHART_COLORS.warm,
                                        }))}
                                />
                            </AnalyticsPanel>
                        </div>
                    </AnalyticsSection>

                    {/* Referral */}
                    <AnalyticsSection
                        title={t('admin.memberAnalytics.sections.referral')}
                        description={t('admin.memberAnalytics.sections.referralDesc')}
                        helpKey="referral"
                    >
                        <div className="grid gap-5 lg:grid-cols-2">
                            <AnalyticsPanel title={t('admin.memberAnalytics.referral.acquisition')}>
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <AnalyticsMetricList
                                        showBar
                                        items={[
                                            {
                                                key: 'organic',
                                                label: t('admin.memberAnalytics.referral.organic'),
                                                value: data.referral.organic.count,
                                                percent: data.referral.organic.percent,
                                                color: CHART_COLORS.primary,
                                            },
                                            {
                                                key: 'referred',
                                                label: t('admin.memberAnalytics.referral.referred'),
                                                value: data.referral.referred.count,
                                                percent: data.referral.referred.percent,
                                                color: CHART_COLORS.secondary,
                                            },
                                        ]}
                                    />
                                    <AnalyticsDonutChart
                                        height={200}
                                        data={[
                                            {
                                                key: 'organic',
                                                name: t('admin.memberAnalytics.referral.organic'),
                                                value: data.referral.organic.count,
                                                color: CHART_COLORS.primary,
                                            },
                                            {
                                                key: 'referred',
                                                name: t('admin.memberAnalytics.referral.referred'),
                                                value: data.referral.referred.count,
                                                color: CHART_COLORS.secondary,
                                            },
                                        ]}
                                    />
                                </div>
                            </AnalyticsPanel>

                            <AnalyticsPanel title={t('admin.memberAnalytics.referral.funnel')}>
                                <AnalyticsStepList
                                    items={data.referral.funnel.map((s) => ({
                                        key: s.key,
                                        label: label('referralStatus', s.key),
                                        count: s.count,
                                        percent: s.percent,
                                    }))}
                                />
                                <p className="mt-3 text-xs text-muted-foreground">
                                    {t('admin.memberAnalytics.referral.avgInvites', {
                                        avg: data.referral.avg_invites_per_referrer,
                                    })}
                                </p>
                            </AnalyticsPanel>
                        </div>
                    </AnalyticsSection>

                    {/* Trust & Moderation */}
                    <AnalyticsSection
                        title={t('admin.memberAnalytics.sections.trust')}
                        description={t('admin.memberAnalytics.sections.trustDesc')}
                        helpKey="trust"
                        tone="warning"
                    >
                        <div className="mb-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                            <AdminStatCard
                                title={t('admin.memberAnalytics.trust.suspended')}
                                value={formatCoins(data.trust_moderation.suspended, locale)}
                                icon={ShieldCheck}
                                iconClassName="text-amber-600 bg-amber-50"
                            />
                            <AdminStatCard
                                title={t('admin.memberAnalytics.trust.banned')}
                                value={formatCoins(data.trust_moderation.banned, locale)}
                                icon={ShieldCheck}
                                iconClassName="text-red-600 bg-red-50"
                            />
                            <AdminStatCard
                                title={t('admin.memberAnalytics.trust.deleted')}
                                value={formatCoins(data.trust_moderation.deleted, locale)}
                                icon={Users}
                                iconClassName="text-zinc-600 bg-zinc-100"
                            />
                            <AdminStatCard
                                title={t('admin.memberAnalytics.trust.verificationRejected')}
                                value={formatCoins(data.trust_moderation.verification_rejected, locale)}
                                icon={ShieldCheck}
                                iconClassName="text-orange-600 bg-orange-50"
                            />
                        </div>
                        <div className="grid gap-5 lg:grid-cols-3">
                            <AnalyticsPanel title={t('admin.memberAnalytics.trust.statusBreakdown')}>
                                <AnalyticsMetricList
                                    items={data.trust_moderation.account_status_breakdown.map((s, i) => ({
                                        key: s.key,
                                        label: label('accountStatus', s.key),
                                        value: s.count,
                                        percent: s.percent,
                                        color: [CHART_COLORS.warm, CHART_COLORS.danger, CHART_COLORS.muted, CHART_COLORS.primary][i % 4],
                                    }))}
                                />
                                <div className="mt-4">
                                    <AnalyticsDonutChart
                                        height={180}
                                        data={data.trust_moderation.account_status_breakdown.map((s, i) => ({
                                            key: s.key,
                                            name: label('accountStatus', s.key),
                                            value: s.count,
                                            color: [CHART_COLORS.warm, CHART_COLORS.danger, CHART_COLORS.muted, CHART_COLORS.primary][i % 4],
                                        }))}
                                    />
                                </div>
                            </AnalyticsPanel>

                            <AnalyticsPanel title={t('admin.memberAnalytics.trust.reports')}>
                                <AnalyticsStatBars
                                    items={data.trust_moderation.reports_by_reason.slice(0, 8).map((r) => ({
                                        key: r.key,
                                        label: r.key,
                                        value: r.count,
                                        color: CHART_COLORS.danger,
                                    }))}
                                />
                            </AnalyticsPanel>

                            <AnalyticsPanel title={t('admin.memberAnalytics.trust.deletionReasons')}>
                                <AnalyticsStatBars
                                    items={data.trust_moderation.deletion_reasons.map((r) => ({
                                        key: r.key,
                                        label: r.key.length > 40 ? `${r.key.slice(0, 40)}…` : r.key,
                                        value: r.count,
                                        color: CHART_COLORS.muted,
                                    }))}
                                />
                                <p className="mt-3 text-xs text-muted-foreground">
                                    {t('admin.memberAnalytics.trust.blocks', {
                                        given: data.trust_moderation.blocks_given_total,
                                        received: data.trust_moderation.blocks_received_total,
                                    })}
                                </p>
                            </AnalyticsPanel>
                        </div>
                    </AnalyticsSection>
                </>
            )}
        </div>
    );
}
