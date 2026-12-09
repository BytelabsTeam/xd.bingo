import { useState } from 'react';
import { Link } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { useQuery } from '@tanstack/react-query';
import { Eye, Lock, Unlock } from 'lucide-react';
import { adminMembersApi } from '@/api/admin/members';
import {
    AdminDataTable,
    AdminEmptyState,
    AdminTableBody,
    AdminTableCell,
    AdminTableHead,
    AdminTableHeaderCell,
    AdminTableRow,
} from '@/components/admin/AdminDataTable';
import { AdminPagination } from '@/components/admin/AdminPagination';
import { AdminStatCard } from '@/components/admin/AdminStatCard';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import { Skeleton } from '@/components/ui/skeleton';
import { useLocale } from '@/hooks/useLocale';
import { formatDateTime } from '@/lib/utils';
import type { AdminMemberProfileViewRow, AdminMemberProfileViewsSummary } from '@/types/admin';

type ProfileViewSide = 'sent' | 'received';

interface Member360ProfileViewsSectionProps {
    userId: number;
    onOpenSession?: (sessionId: number) => void;
}

export function Member360ProfileViewsSection({
    userId,
    onOpenSession,
}: Member360ProfileViewsSectionProps) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const [side, setSide] = useState<ProfileViewSide>('received');
    const [page, setPage] = useState(1);

    const viewsQuery = useQuery({
        queryKey: ['admin-member-profile-views', userId, side, page],
        queryFn: () => adminMembersApi.profileViews(userId, side, page),
        enabled: userId > 0,
    });

    const summary = viewsQuery.data?.summary;
    const rows = viewsQuery.data?.data ?? [];

    return (
        <div className="space-y-4">
            {summary ? (
                <ProfileViewSummaryCards summary={summary} />
            ) : viewsQuery.isLoading ? (
                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    {Array.from({ length: 4 }).map((_, i) => (
                        <Skeleton key={i} className="h-24 w-full rounded-xl" />
                    ))}
                </div>
            ) : null}

            <Card>
                <CardHeader className="flex flex-row flex-wrap items-center justify-between gap-2 space-y-0">
                    <h3 className="font-semibold">{t('admin.member360.profileViews.title')}</h3>
                    <div className="flex flex-wrap gap-1">
                        {(['sent', 'received'] as const).map((tab) => (
                            <Button
                                key={tab}
                                type="button"
                                size="sm"
                                variant={side === tab ? 'default' : 'outline'}
                                onClick={() => {
                                    setSide(tab);
                                    setPage(1);
                                }}
                            >
                                {t(`admin.member360.profileViews.side.${tab}`)}
                            </Button>
                        ))}
                    </div>
                </CardHeader>
                <CardContent>
                    {viewsQuery.isLoading ? (
                        <Skeleton className="h-40 w-full rounded-xl" />
                    ) : rows.length === 0 ? (
                        <AdminEmptyState message={t('admin.member360.profileViews.empty')} />
                    ) : (
                        <>
                            <AdminDataTable>
                                <AdminTableHead>
                                    <AdminTableRow>
                                        <AdminTableHeaderCell>
                                            {t('admin.member360.profileViews.colCounterparty')}
                                        </AdminTableHeaderCell>
                                        <AdminTableHeaderCell>
                                            {t('admin.member360.profileViews.colStatus')}
                                        </AdminTableHeaderCell>
                                        <AdminTableHeaderCell>
                                            {t('admin.member360.profileViews.colFirstViewed')}
                                        </AdminTableHeaderCell>
                                        <AdminTableHeaderCell>
                                            {t('admin.member360.profileViews.colLastViewed')}
                                        </AdminTableHeaderCell>
                                        <AdminTableHeaderCell>
                                            {t('admin.member360.profileViews.colUnlockedAt')}
                                        </AdminTableHeaderCell>
                                        <AdminTableHeaderCell>
                                            {t('admin.member360.profileViews.colSession')}
                                        </AdminTableHeaderCell>
                                    </AdminTableRow>
                                </AdminTableHead>
                                <AdminTableBody>
                                    {rows.map((row) => (
                                        <ProfileViewRow
                                            key={row.id}
                                            row={row}
                                            locale={locale}
                                            onOpenSession={onOpenSession}
                                        />
                                    ))}
                                </AdminTableBody>
                            </AdminDataTable>
                            {viewsQuery.data?.meta && (
                                <AdminPagination meta={viewsQuery.data.meta} onPageChange={setPage} />
                            )}
                        </>
                    )}
                </CardContent>
            </Card>
        </div>
    );
}

function ProfileViewSummaryCards({ summary }: { summary: AdminMemberProfileViewsSummary }) {
    const { t } = useTranslation();

    return (
        <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <AdminStatCard
                title={t('admin.member360.profileViews.stats.sent')}
                value={summary.sent}
                icon={Eye}
            />
            <AdminStatCard
                title={t('admin.member360.profileViews.stats.received')}
                value={summary.received}
                subtitle={t('admin.member360.profileViews.stats.receivedLocked', {
                    count: summary.received_locked,
                })}
                icon={Eye}
            />
            <AdminStatCard
                title={t('admin.member360.profileViews.stats.unlocked')}
                value={summary.received_unlocked}
                subtitle={t('admin.member360.profileViews.stats.unlockedPaid', {
                    count: summary.received_unlocked_paid,
                })}
                icon={Unlock}
            />
        </div>
    );
}

function ProfileViewRow({
    row,
    locale,
    onOpenSession,
}: {
    row: AdminMemberProfileViewRow;
    locale: string;
    onOpenSession?: (sessionId: number) => void;
}) {
    const { t } = useTranslation();

    return (
        <AdminTableRow>
            <AdminTableCell>
                {row.counterparty ? (
                    <Link
                        to={`/admin/members/${row.counterparty.id}`}
                        className="font-medium text-brand hover:underline"
                    >
                        {row.counterparty.display_name ?? `#${row.counterparty.id}`}
                    </Link>
                ) : (
                    '—'
                )}
            </AdminTableCell>
            <AdminTableCell>
                <ProfileViewStatusBadges row={row} />
            </AdminTableCell>
            <AdminTableCell>{formatDateTime(row.created_at, locale)}</AdminTableCell>
            <AdminTableCell>{formatDateTime(row.last_viewed_at, locale)}</AdminTableCell>
            <AdminTableCell>{formatDateTime(row.unlocked_at, locale)}</AdminTableCell>
            <AdminTableCell>
                {row.chat_session_id ? (
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={() => onOpenSession?.(row.chat_session_id!)}
                    >
                        #{row.chat_session_id}
                    </Button>
                ) : (
                    '—'
                )}
            </AdminTableCell>
        </AdminTableRow>
    );
}

function ProfileViewStatusBadges({ row }: { row: AdminMemberProfileViewRow }) {
    const { t } = useTranslation();

    return (
        <div className="flex flex-wrap gap-1">
            {!row.unlocked ? (
                <Badge variant="secondary">
                    <Lock className="me-1 h-3 w-3" />
                    {t('admin.member360.profileViews.badge.locked')}
                </Badge>
            ) : (
                <Badge variant="default">
                    <Unlock className="me-1 h-3 w-3" />
                    {row.unlock_kind === 'paid'
                        ? t('admin.member360.profileViews.badge.unlockedPaid')
                        : t('admin.member360.profileViews.badge.unlocked')}
                </Badge>
            )}
        </div>
    );
}
