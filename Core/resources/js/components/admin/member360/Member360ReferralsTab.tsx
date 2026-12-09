import { useTranslation } from 'react-i18next';
import { Link } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { adminMembersApi } from '@/api/admin/members';
import { AdminEmptyState } from '@/components/admin/AdminDataTable';
import { AdminStatCard } from '@/components/admin/AdminStatCard';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import { Skeleton } from '@/components/ui/skeleton';
import { useLocale } from '@/hooks/useLocale';
import { formatCoins, formatDateTime } from '@/lib/utils';
import type { AdminMemberDetail } from '@/types/admin';
import { Gift, UserPlus, Users } from 'lucide-react';

interface Member360ReferralsTabProps {
    userId: number;
    detail: AdminMemberDetail;
}

export function Member360ReferralsTab({ userId, detail }: Member360ReferralsTabProps) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const referrer = detail.member.referred_by;

    const insightsQuery = useQuery({
        queryKey: ['admin-member-insights-referrals', userId],
        queryFn: () => adminMembersApi.insightsReferrals(userId),
        enabled: userId > 0,
    });

    const referrals = insightsQuery.data?.referrals;

    if (insightsQuery.isLoading && !referrals) {
        return <Skeleton className="h-96 w-full rounded-xl" />;
    }

    if (!referrals) {
        return <AdminEmptyState message={t('common.error')} />;
    }

    return (
        <div className="space-y-6">
            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <AdminStatCard
                    title={t('admin.member360.referrals.invites')}
                    value={formatCoins(referrals.invites_count, locale)}
                    icon={UserPlus}
                />
                <AdminStatCard
                    title={t('admin.member360.referrals.qualified')}
                    value={formatCoins(referrals.qualified_count, locale)}
                    icon={Users}
                />
                <AdminStatCard
                    title={t('admin.member360.referrals.rewarded')}
                    value={formatCoins(referrals.rewarded_count, locale)}
                    icon={Gift}
                />
                <AdminStatCard
                    title={t('admin.member360.referrals.milestoneQualified')}
                    value={formatCoins(referrals.milestone_qualified_count ?? 0, locale)}
                    icon={Gift}
                    iconClassName="text-amber-600 bg-amber-500/15"
                />
            </div>

            {referrals.milestones && referrals.milestones.length > 0 && (
                <Card>
                    <CardHeader>
                        <h3 className="font-semibold">{t('admin.member360.referrals.milestones')}</h3>
                    </CardHeader>
                    <CardContent className="space-y-2 text-sm">
                        {referrals.milestones.map((milestone) => (
                            <div key={milestone.milestone_key} className="flex items-center justify-between">
                                <span>
                                    {milestone.plan_code.toUpperCase()} ({milestone.threshold})
                                </span>
                                <span className="text-muted-foreground">
                                    {milestone.claimed
                                        ? milestone.granted
                                            ? t('admin.member360.referrals.milestoneGranted')
                                            : t('admin.member360.referrals.milestoneClaimed')
                                        : t('admin.member360.referrals.milestoneLocked')}
                                </span>
                            </div>
                        ))}
                        {referrals.next_milestone && (
                            <p className="pt-2 text-muted-foreground">
                                {t('admin.member360.referrals.nextMilestone', {
                                    remaining: referrals.next_milestone.remaining,
                                    plan: referrals.next_milestone.plan_code,
                                })}
                            </p>
                        )}
                    </CardContent>
                </Card>
            )}

            {referrer && (
                <Card>
                    <CardHeader>
                        <h3 className="font-semibold">{t('admin.member360.referrals.referredBy')}</h3>
                    </CardHeader>
                    <CardContent className="text-sm">
                        <Link to={`/admin/members/${referrer.id}`} className="font-medium text-brand hover:underline">
                            {referrer.display_name ?? `#${referrer.id}`}
                        </Link>
                        <p className="mt-1 font-mono text-xs text-muted-foreground">{referrer.referral_code}</p>
                    </CardContent>
                </Card>
            )}

            <Card>
                <CardHeader>
                    <h3 className="font-semibold">{t('admin.member360.referrals.referees')}</h3>
                </CardHeader>
                <CardContent>
                    {referrals.referees.length === 0 ? (
                        <p className="text-sm text-muted-foreground">{t('admin.member360.referrals.noReferees')}</p>
                    ) : (
                        <ul className="space-y-2">
                            {referrals.referees.map((ref) => (
                                <li
                                    key={ref.id}
                                    className="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-muted px-3 py-2 text-sm"
                                >
                                    <Link to={`/admin/members/${ref.id}`} className="font-medium text-brand hover:underline">
                                        {ref.display_name ?? `#${ref.id}`}
                                    </Link>
                                    <span className="text-muted-foreground">
                                        {ref.referral_status ?? '—'}
                                        {ref.created_at && ` · ${formatDateTime(ref.created_at, locale)}`}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </CardContent>
            </Card>
        </div>
    );
}
