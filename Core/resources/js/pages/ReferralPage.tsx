import { useTranslation } from 'react-i18next';
import { useQuery } from '@tanstack/react-query';
import { referralApi } from '@/api/referral';
import { TopBar } from '@/components/layout/TopBar';
import { PageScroll, PageTransition } from '@/components/layout/PageTransition';
import { ReferralShareCard } from '@/components/referral/ReferralShareCard';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent } from '@/components/ui/card';
import { Skeleton } from '@/components/ui/skeleton';
import { useLocale } from '@/hooks/useLocale';
import { formatDateTime } from '@/lib/utils';

export function ReferralPage() {
    const { t } = useTranslation();
    const { locale } = useLocale();

    const { data: code, isLoading: codeLoading } = useQuery({
        queryKey: ['referral-code'],
        queryFn: referralApi.code,
    });

    const { data: invites = [], isLoading: invitesLoading } = useQuery({
        queryKey: ['referral-invites'],
        queryFn: referralApi.invites,
    });

    const { data: summary, isLoading: summaryLoading } = useQuery({
        queryKey: ['referral-rewards-summary'],
        queryFn: referralApi.rewardsSummary,
    });

    return (
        <PageTransition>
            <TopBar title={t('referral.title')} />

            <PageScroll className="flex flex-col gap-6 p-6">
                {codeLoading ? (
                    <Skeleton className="h-36 w-full rounded-xl" />
                ) : code ? (
                    <ReferralShareCard data={code} />
                ) : null}

                <div>
                    <h2 className="mb-3 font-semibold">{t('referral.milestonesTitle')}</h2>
                    {summaryLoading || !summary ? (
                        <Skeleton className="h-40 w-full rounded-xl" />
                    ) : (
                        <div className="space-y-3">
                            <p className="text-sm text-muted-foreground">
                                {t('referral.qualifiedCount', { count: summary.qualified_count })}
                            </p>
                            {summary.next_milestone && (
                                <p className="text-sm">
                                    {t('referral.nextMilestoneCta', {
                                        remaining: summary.next_milestone.remaining,
                                        plan: t(`referral.plan.${summary.next_milestone.plan_code}`),
                                    })}
                                </p>
                            )}
                            {!summary.next_milestone && summary.qualified_count > 0 && (
                                <p className="text-sm text-muted-foreground">{t('referral.allMilestonesDone')}</p>
                            )}
                            <div className="space-y-2">
                                {summary.milestones.map((milestone) => (
                                    <Card key={milestone.milestone_key}>
                                        <CardContent className="flex items-center justify-between p-4">
                                            <div>
                                                <p className="font-medium">
                                                    {t(`referral.plan.${milestone.plan_code}`)}
                                                </p>
                                                <p className="text-xs text-muted-foreground">
                                                    {t('referral.milestoneThreshold', {
                                                        count: milestone.threshold,
                                                    })}
                                                </p>
                                            </div>
                                            <Badge variant={milestone.claimed ? 'default' : 'secondary'}>
                                                {milestone.claimed
                                                    ? milestone.granted
                                                        ? t('referral.milestoneGranted')
                                                        : t('referral.milestoneClaimed')
                                                    : t('referral.milestoneLocked')}
                                            </Badge>
                                        </CardContent>
                                    </Card>
                                ))}
                            </div>
                        </div>
                    )}
                </div>

                <div>
                    <h2 className="mb-3 font-semibold">{t('referral.invites')}</h2>
                    {invitesLoading ? (
                        <div className="space-y-2">
                            <Skeleton className="h-16 w-full" />
                            <Skeleton className="h-16 w-full" />
                        </div>
                    ) : invites.length === 0 ? (
                        <p className="text-sm text-muted-foreground">{t('referral.noInvites')}</p>
                    ) : (
                        <div className="space-y-2">
                            {invites.map((invite) => (
                                <Card key={invite.user_id}>
                                    <CardContent className="flex items-center justify-between p-4">
                                        <div>
                                            <p className="font-medium">
                                                {invite.display_name ?? t('discover.anonymousName')}
                                            </p>
                                            {invite.invited_at && (
                                                <p className="text-xs text-muted-foreground">
                                                    {formatDateTime(invite.invited_at, locale)}
                                                </p>
                                            )}
                                        </div>
                                        <Badge variant="secondary">
                                            {invite.status
                                                ? t(`referral.status.${invite.status}`)
                                                : '—'}
                                        </Badge>
                                    </CardContent>
                                </Card>
                            ))}
                        </div>
                    )}
                </div>
            </PageScroll>
        </PageTransition>
    );
}
