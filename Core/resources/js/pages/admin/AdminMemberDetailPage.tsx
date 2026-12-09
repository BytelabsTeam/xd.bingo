import { useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { ArrowLeft, Ban, MessageSquare, RotateCcw, ShieldOff, Trash2 } from 'lucide-react';
import { adminMembersApi } from '@/api/admin/members';
import { Member360AnalyticsTab } from '@/components/admin/member360/Member360AnalyticsTab';
import { Member360EconomyTab } from '@/components/admin/member360/Member360EconomyTab';
import { Member360InteractionTab } from '@/components/admin/member360/Member360InteractionTab';
import { Member360MatchingTab } from '@/components/admin/member360/Member360MatchingTab';
import { Member360OverviewTab } from '@/components/admin/member360/Member360OverviewTab';
import { Member360ReferralsTab } from '@/components/admin/member360/Member360ReferralsTab';
import { Member360TrustTab } from '@/components/admin/member360/Member360TrustTab';
import { MEMBER_360_TABS, type Member360Tab } from '@/components/admin/member360/types';
import { AdminDeleteMemberDialog } from '@/components/admin/AdminDeleteMemberDialog';
import { AdminPageHeader } from '@/components/admin/AdminPageHeader';
import { AdminSendMessageDialog } from '@/components/admin/AdminSendMessageDialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import { useToast } from '@/components/ui/toast';
import { resolveApiErrorMessage } from '@/lib/resolve-api-error';
import { UserDisplayName } from '@/components/ui/verified-badge';
import { cn } from '@/lib/utils';
import { isVerifiedMember } from '@/lib/verification';
import type { AdminMemberProfile } from '@/types/admin';

type ActionType = 'suspend' | 'ban' | 'restore';

export function AdminMemberDetailPage() {
    const { t } = useTranslation();
    const { toast } = useToast();
    const queryClient = useQueryClient();
    const { userId } = useParams<{ userId: string }>();
    const id = Number(userId);

    const [tab, setTab] = useState<Member360Tab>('overview');
    const [action, setAction] = useState<ActionType | null>(null);
    const [reason, setReason] = useState('');
    const [loading, setLoading] = useState(false);
    const [deleteOpen, setDeleteOpen] = useState(false);
    const [messageOpen, setMessageOpen] = useState(false);

    const { data, isLoading, isError, refetch } = useQuery({
        queryKey: ['admin-member', id],
        queryFn: () => adminMembersApi.show(id),
        enabled: !Number.isNaN(id),
    });

    const overviewQuery = useQuery({
        queryKey: ['admin-member-overview', id],
        queryFn: () => adminMembersApi.overview(id),
        enabled: !Number.isNaN(id) && tab === 'overview',
    });

    const closeDialog = () => {
        setAction(null);
        setReason('');
    };

    const invalidate = () => {
        void queryClient.invalidateQueries({ queryKey: ['admin-member', id] });
        void queryClient.invalidateQueries({ queryKey: ['admin-member-overview', id] });
        void queryClient.invalidateQueries({ queryKey: ['admin-member-user-analytics', id] });
        void queryClient.invalidateQueries({ queryKey: ['admin-member-insights-engagement', id] });
        void queryClient.invalidateQueries({ queryKey: ['admin-member-insights-economy', id] });
        void queryClient.invalidateQueries({ queryKey: ['admin-member-insights-referrals', id] });
        void queryClient.invalidateQueries({ queryKey: ['admin-member-insights-matching', id] });
        void queryClient.invalidateQueries({ queryKey: ['admin-member-insights-trust', id] });
        void queryClient.invalidateQueries({ queryKey: ['admin-member-sessions', id] });
        void queryClient.invalidateQueries({ queryKey: ['admin-member-likes', id] });
        void queryClient.invalidateQueries({ queryKey: ['admin-member-session-messages', id] });
        void queryClient.invalidateQueries({ queryKey: ['admin-member-transactions', id] });
        void queryClient.invalidateQueries({ queryKey: ['admin-member-reports', id] });
        void queryClient.invalidateQueries({ queryKey: ['admin-members'] });
    };

    const handleConfirm = async () => {
        if (!data) return;
        setLoading(true);
        try {
            switch (action) {
                case 'suspend':
                    await adminMembersApi.suspend(id, reason ? { reason } : undefined);
                    toast({ title: t('admin.memberDetail.suspended') });
                    break;
                case 'ban':
                    await adminMembersApi.ban(id, reason ? { reason } : undefined);
                    toast({ title: t('admin.memberDetail.banned') });
                    break;
                case 'restore':
                    await adminMembersApi.restore(id);
                    toast({ title: t('admin.memberDetail.restored') });
                    break;
            }
            invalidate();
            closeDialog();
        } catch (err) {
            toast({
                title: resolveApiErrorMessage(err, t),
                variant: 'destructive',
            });
        } finally {
            setLoading(false);
        }
    };

    if (Number.isNaN(id)) {
        return null;
    }

    const member = data?.member;
    const status = data?.account_status;
    const onboardingStatus = overviewQuery.data?.onboarding.latest_session?.status;

    return (
        <div>
            <Button variant="ghost" size="sm" asChild className="mb-4">
                <Link to="/admin/members">
                    <ArrowLeft className="h-4 w-4" />
                    {t('admin.memberDetail.back')}
                </Link>
            </Button>

            {isLoading ? (
                <Skeleton className="mb-6 h-24 w-full rounded-xl" />
            ) : isError || !data ? (
                <div className="rounded-lg border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-700">
                    {t('common.error')}
                </div>
            ) : (
                <>
                    <AdminPageHeader
                        title={
                            <div className="flex items-center gap-3">
                                <MemberAvatar member={member} />
                                <UserDisplayName
                                    verified={isVerifiedMember(member?.verification_status)}
                                    className="gap-1.5 text-2xl font-bold tracking-tight text-foreground"
                                >
                                    {member?.display_name ?? `#${id}`}
                                </UserDisplayName>
                            </div>
                        }
                        description={t('admin.member360.subtitle', { id })}
                        actions={
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={() => {
                                    void refetch();
                                    if (tab === 'overview') {
                                        void overviewQuery.refetch();
                                    }
                                    invalidate();
                                }}
                            >
                                {t('common.refresh')}
                            </Button>
                        }
                    />

                    <div className="mb-4 flex flex-wrap gap-2">
                        <Badge
                            variant={
                                status === 'Active'
                                    ? 'success'
                                    : status === 'Suspended'
                                      ? 'secondary'
                                      : status === 'Deleted'
                                        ? 'outline'
                                        : 'destructive'
                            }
                        >
                            {t(`admin.accountStatus.${status}`)}
                        </Badge>
                        {member?.verification_status && (
                            <Badge variant={isVerifiedMember(member.verification_status) ? 'success' : 'secondary'}>
                                {t(`common.${member.verification_status.toLowerCase()}`)}
                            </Badge>
                        )}
                        {member && (
                            <Badge variant={member.onboarding_completed ? 'success' : 'secondary'}>
                                {member.onboarding_completed
                                    ? t('admin.member360.profile.onboardingComplete')
                                    : onboardingStatus === 'Abandoned'
                                      ? t('admin.member360.onboarding.statusAbandoned')
                                      : onboardingStatus === 'InProgress'
                                        ? t('admin.member360.onboarding.statusInProgress')
                                        : t('admin.member360.profile.onboardingIncomplete')}
                            </Badge>
                        )}
                    </div>

                    <div className="mb-6 flex flex-wrap gap-2">
                        {status !== 'Deleted' && (
                            <Button variant="outline" size="sm" onClick={() => setMessageOpen(true)}>
                                <MessageSquare className="h-4 w-4" />
                                {t('admin.members.sendMessage')}
                            </Button>
                        )}
                        {status === 'Active' && (
                            <>
                                <Button variant="outline" size="sm" onClick={() => setAction('suspend')}>
                                    <ShieldOff className="h-4 w-4" />
                                    {t('admin.memberDetail.suspend')}
                                </Button>
                                <Button variant="destructive" size="sm" onClick={() => setAction('ban')}>
                                    <Ban className="h-4 w-4" />
                                    {t('admin.memberDetail.ban')}
                                </Button>
                                <Button variant="destructive" size="sm" onClick={() => setDeleteOpen(true)}>
                                    <Trash2 className="h-4 w-4" />
                                    {t('admin.memberDetail.deleteAccount')}
                                </Button>
                            </>
                        )}
                        {status !== 'Active' && status !== 'Deleted' && (
                            <Button variant="outline" size="sm" onClick={() => setAction('restore')}>
                                <RotateCcw className="h-4 w-4" />
                                {t('admin.memberDetail.restore')}
                            </Button>
                        )}
                    </div>

                    {status === 'Deleted' && data.deletion_reason && (
                        <Card className="mb-6 border-destructive/30">
                            <CardHeader>
                                <h3 className="font-semibold">{t('admin.memberDetail.deleteAccount')}</h3>
                            </CardHeader>
                            <CardContent className="space-y-2 text-sm">
                                {data.deleted_at && (
                                    <p>
                                        <span className="text-muted-foreground">{t('admin.memberDetail.deletedAt')}: </span>
                                        {data.deleted_at}
                                    </p>
                                )}
                                <p>
                                    <span className="text-muted-foreground">{t('admin.memberDetail.deletionReason')}: </span>
                                    {data.deletion_reason}
                                </p>
                                {data.deleted_by && (
                                    <p>
                                        <span className="text-muted-foreground">{t('admin.memberDetail.deletedBy')}: </span>
                                        {data.deleted_by.display_name ?? `#${data.deleted_by.id}`}
                                    </p>
                                )}
                            </CardContent>
                        </Card>
                    )}

                    {data.active_session && (
                        <Card className="mb-6">
                            <CardHeader>
                                <h3 className="font-semibold">{t('admin.memberDetail.activeSession')}</h3>
                            </CardHeader>
                            <CardContent className="flex flex-wrap gap-4 text-sm">
                                <div>
                                    <span className="text-muted-foreground">{t('admin.memberDetail.sessionId')}</span>
                                    <p className="font-medium">#{data.active_session.id}</p>
                                </div>
                                <div>
                                    <span className="text-muted-foreground">{t('admin.memberDetail.productLine')}</span>
                                    <p className="font-medium">{data.active_session.product_line}</p>
                                </div>
                                {data.active_session.partner && (
                                    <div>
                                        <span className="text-muted-foreground">{t('admin.memberDetail.partner')}</span>
                                        <p className="font-medium">
                                            {data.active_session.partner.display_name ?? t('common.anonymous')}
                                        </p>
                                    </div>
                                )}
                            </CardContent>
                        </Card>
                    )}

                    <div className="mb-6 flex flex-wrap gap-1 rounded-lg border border-border bg-muted/40 p-1">
                        {MEMBER_360_TABS.map((tabId) => (
                            <button
                                key={tabId}
                                type="button"
                                onClick={() => setTab(tabId)}
                                className={cn(
                                    'rounded-md px-3 py-2 text-sm font-medium transition-colors',
                                    tab === tabId
                                        ? 'bg-card text-foreground shadow-sm'
                                        : 'text-muted-foreground hover:text-foreground',
                                )}
                            >
                                {t(`admin.member360.tabs.${tabId}`)}
                            </button>
                        ))}
                    </div>

                    {tab === 'overview' &&
                        (overviewQuery.isLoading || !overviewQuery.data ? (
                            <Skeleton className="h-96 w-full rounded-xl" />
                        ) : (
                            <Member360OverviewTab
                                detail={data}
                                overview={overviewQuery.data}
                                onRefresh={invalidate}
                            />
                        ))}
                    {tab === 'analytics' && (
                        <Member360AnalyticsTab userId={id} onNavigateTab={setTab} />
                    )}
                    {tab === 'interaction' && <Member360InteractionTab userId={id} />}
                    {tab === 'economy' && <Member360EconomyTab userId={id} />}
                    {tab === 'referrals' && <Member360ReferralsTab userId={id} detail={data} />}
                    {tab === 'matching' && <Member360MatchingTab userId={id} />}
                    {tab === 'trust' && <Member360TrustTab userId={id} />}
                </>
            )}

            <Dialog open={action !== null} onOpenChange={(open) => !open && closeDialog()}>
                <DialogContent className="max-w-md">
                    <DialogHeader>
                        <DialogTitle>
                            {action === 'suspend' && t('admin.memberDetail.suspend')}
                            {action === 'ban' && t('admin.memberDetail.ban')}
                            {action === 'restore' && t('admin.memberDetail.restore')}
                        </DialogTitle>
                    </DialogHeader>

                    {(action === 'suspend' || action === 'ban') && (
                        <Input
                            placeholder={t('admin.memberDetail.reasonPlaceholder')}
                            value={reason}
                            onChange={(e) => setReason(e.target.value)}
                        />
                    )}

                    {action === 'restore' && (
                        <p className="text-sm text-muted-foreground">{t('admin.memberDetail.restoreConfirm')}</p>
                    )}

                    <DialogFooter>
                        <Button variant="outline" onClick={closeDialog} disabled={loading}>
                            {t('common.cancel')}
                        </Button>
                        <Button
                            variant={action === 'ban' ? 'destructive' : 'default'}
                            onClick={() => void handleConfirm()}
                            disabled={loading}
                        >
                            {loading ? t('common.loading') : t('common.confirm')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <AdminDeleteMemberDialog
                open={deleteOpen}
                onOpenChange={setDeleteOpen}
                memberId={id}
                memberName={member?.display_name}
                onDeleted={() => {
                    invalidate();
                    void refetch();
                }}
            />

            <AdminSendMessageDialog
                open={messageOpen}
                onOpenChange={setMessageOpen}
                memberId={id}
                memberName={member?.display_name}
            />
        </div>
    );
}

function MemberAvatar({ member }: { member?: AdminMemberProfile }) {
    const avatarUrl =
        member?.avatar_url ??
        (member?.avatar_path ? `/storage/${member.avatar_path}` : null) ??
        member?.photos?.find((p) => p.is_primary)?.url ??
        member?.photos?.[0]?.url ??
        null;

    return (
        <div
            className={cn(
                'h-12 w-12 shrink-0 overflow-hidden rounded-full border bg-muted',
                !avatarUrl && 'flex items-center justify-center text-sm font-semibold text-muted-foreground',
            )}
        >
            {avatarUrl ? (
                <img src={avatarUrl} alt="" className="h-full w-full object-cover" />
            ) : (
                (member?.display_name?.[0] ?? '?').toUpperCase()
            )}
        </div>
    );
}
