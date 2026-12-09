import { Activity, CreditCard, MessageSquare, Sparkles, Users } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { useQuery } from '@tanstack/react-query';
import { adminAnalyticsApi } from '@/api/admin/analytics';
import { AdminPageHeader } from '@/components/admin/AdminPageHeader';
import { AdminStatCard } from '@/components/admin/AdminStatCard';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import { Skeleton } from '@/components/ui/skeleton';
import { useLocale } from '@/hooks/useLocale';
import { formatCoins } from '@/lib/utils';
import type { Platform } from '@/types/api';

const platforms: Platform[] = ['Bale', 'Telegram', 'Web'];

export function AdminDashboardPage() {
    const { t } = useTranslation();
    const { locale } = useLocale();

    const { data, isLoading, isError, refetch } = useQuery({
        queryKey: ['admin-analytics-overview'],
        queryFn: adminAnalyticsApi.overview,
    });

    const maxPlatformCount = Math.max(
        1,
        ...platforms.map((p) => data?.members.by_platform[p] ?? 0),
    );

    return (
        <div>
            <AdminPageHeader
                title={t('admin.dashboard.title')}
                description={t('admin.dashboard.description')}
                actions={
                    <Button variant="outline" size="sm" onClick={() => void refetch()}>
                        {t('common.refresh')}
                    </Button>
                }
            />

            {isError && (
                <div className="mb-6 rounded-lg border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-700">
                    {t('common.error')}
                </div>
            )}

            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                {isLoading ? (
                    Array.from({ length: 4 }).map((_, i) => (
                        <Skeleton key={i} className="h-28 rounded-xl" />
                    ))
                ) : (
                    <>
                        <AdminStatCard
                            title={t('admin.dashboard.totalMembers')}
                            value={formatCoins(data?.members.total ?? 0, locale)}
                            icon={Users}
                            iconClassName="text-blue-600 bg-blue-50"
                        />
                        <AdminStatCard
                            title={t('admin.dashboard.verifiedPercent')}
                            value={`${(data?.members.verified_percent ?? 0).toFixed(1)}%`}
                            subtitle={t('admin.dashboard.verifiedCount', {
                                count: data?.members.verified_count ?? 0,
                            })}
                            icon={Users}
                            iconClassName="text-emerald-600 bg-emerald-500/15"
                        />
                        <AdminStatCard
                            title={t('admin.dashboard.activeSessions')}
                            value={formatCoins(data?.engagement.active_sessions ?? 0, locale)}
                            icon={Activity}
                            iconClassName="text-violet-600 bg-violet-50"
                        />
                        <AdminStatCard
                            title={t('admin.dashboard.messagesToday')}
                            value={formatCoins(data?.engagement.messages_today ?? 0, locale)}
                            icon={MessageSquare}
                            iconClassName="text-amber-600 bg-amber-500/15"
                        />
                    </>
                )}
            </div>

            <div className="mt-8 grid gap-6 lg:grid-cols-2">
                <Card>
                    <CardHeader className="pb-2">
                        <h3 className="text-base font-semibold">{t('admin.dashboard.platformBreakdown')}</h3>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        {isLoading ? (
                            <Skeleton className="h-32 w-full" />
                        ) : (
                            platforms.map((platform) => {
                                const count = data?.members.by_platform[platform] ?? 0;
                                const pct = (count / maxPlatformCount) * 100;
                                return (
                                    <div key={platform}>
                                        <div className="mb-1 flex justify-between text-sm">
                                            <span className="font-medium text-foreground">
                                                {t(`admin.platform.${platform}`)}
                                            </span>
                                            <span className="text-muted-foreground">
                                                {formatCoins(count, locale)}
                                            </span>
                                        </div>
                                        <div className="h-2 overflow-hidden rounded-full bg-muted">
                                            <div
                                                className="h-full rounded-full bg-brand transition-all"
                                                style={{ width: `${pct}%` }}
                                            />
                                        </div>
                                    </div>
                                );
                            })
                        )}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader className="pb-2">
                        <h3 className="text-base font-semibold">{t('admin.dashboard.economy30Days')}</h3>
                    </CardHeader>
                    <CardContent>
                        {isLoading ? (
                            <Skeleton className="h-32 w-full" />
                        ) : (
                            <div className="space-y-3">
                                <div className="flex items-center justify-between rounded-lg bg-muted px-4 py-3">
                                    <div className="flex items-center gap-2">
                                        <CreditCard className="h-4 w-4 text-muted-foreground" />
                                        <span className="text-sm font-medium text-foreground">
                                            {t('admin.dashboard.payments30Days')}
                                        </span>
                                    </div>
                                    <div className="text-end text-sm">
                                        <p className="font-semibold text-foreground">
                                            {formatCoins(data?.economy.last_30_days.payments.total_irr ?? 0, locale)}{' '}
                                            IRR
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            {t('admin.dashboard.txCount', {
                                                count: data?.economy.last_30_days.payments.count ?? 0,
                                            })}
                                        </p>
                                    </div>
                                </div>
                                <div className="flex items-center justify-between rounded-lg bg-muted px-4 py-3">
                                    <div className="flex items-center gap-2">
                                        <Sparkles className="h-4 w-4 text-muted-foreground" />
                                        <span className="text-sm font-medium text-foreground">
                                            {t('admin.dashboard.activeSubscriptions')}
                                        </span>
                                    </div>
                                    <p className="font-semibold text-foreground">
                                        {formatCoins(data?.economy.last_30_days.active_subscriptions ?? 0, locale)}
                                    </p>
                                </div>
                            </div>
                        )}
                    </CardContent>
                </Card>
            </div>
        </div>
    );
}
