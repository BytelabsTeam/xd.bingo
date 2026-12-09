import { useTranslation } from 'react-i18next';
import { useQuery } from '@tanstack/react-query';
import { adminMembersApi } from '@/api/admin/members';
import { AdminEmptyState } from '@/components/admin/AdminDataTable';
import { AdminStatCard } from '@/components/admin/AdminStatCard';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import { Skeleton } from '@/components/ui/skeleton';
import { useLocale } from '@/hooks/useLocale';
import { formatCoins } from '@/lib/utils';
import { Eye, Sparkles, Shuffle, Users } from 'lucide-react';

interface Member360MatchingTabProps {
    userId: number;
}

export function Member360MatchingTab({ userId }: Member360MatchingTabProps) {
    const { t } = useTranslation();
    const { locale } = useLocale();

    const insightsQuery = useQuery({
        queryKey: ['admin-member-insights-matching', userId],
        queryFn: () => adminMembersApi.insightsMatching(userId),
        enabled: userId > 0,
    });

    const matching = insightsQuery.data?.matching;
    const discovery = insightsQuery.data?.discovery;

    if (insightsQuery.isLoading && !matching) {
        return <Skeleton className="h-96 w-full rounded-xl" />;
    }

    if (!matching || !discovery) {
        return <AdminEmptyState message={t('common.error')} />;
    }

    return (
        <div className="space-y-6">
            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <AdminStatCard
                    title={t('admin.member360.matching.queueJoins')}
                    value={formatCoins(matching.queue_joins, locale)}
                    icon={Shuffle}
                />
                <AdminStatCard
                    title={t('admin.member360.matching.totalMatches')}
                    value={formatCoins(matching.total_matches, locale)}
                    icon={Users}
                />
                <AdminStatCard
                    title={t('admin.member360.matching.reveals')}
                    value={formatCoins(matching.reveal_count, locale)}
                    icon={Eye}
                />
                <AdminStatCard
                    title={t('admin.member360.matching.boostDays')}
                    value={formatCoins(discovery.boost_days_remaining ?? 0, locale)}
                    icon={Sparkles}
                />
            </div>

            <Card>
                <CardHeader>
                    <h3 className="font-semibold">{t('admin.member360.matching.queueStatus')}</h3>
                </CardHeader>
                <CardContent className="text-sm">
                    <p className="text-muted-foreground">{t('admin.member360.matching.currentStatus')}</p>
                    <p className="mt-1 font-medium">{matching.current_queue_status ?? t('admin.member360.none')}</p>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <h3 className="font-semibold">{t('admin.member360.discovery.title')}</h3>
                </CardHeader>
                <CardContent className="grid gap-4 sm:grid-cols-2 text-sm">
                    <div>
                        <p className="text-muted-foreground">{t('admin.member360.discovery.boostActive')}</p>
                        <p className="mt-1 text-xl font-bold">
                            {discovery.boost_active ? t('admin.member360.yes') : t('admin.member360.no')}
                        </p>
                    </div>
                    <div>
                        <p className="text-muted-foreground">{t('admin.member360.matching.boostDays')}</p>
                        <p className="mt-1 text-xl font-bold">
                            {formatCoins(discovery.boost_days_remaining ?? 0, locale)}
                        </p>
                    </div>
                </CardContent>
            </Card>
        </div>
    );
}
