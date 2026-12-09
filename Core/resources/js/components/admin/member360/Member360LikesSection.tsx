import { useState } from 'react';
import { Link } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { useQuery } from '@tanstack/react-query';
import { Heart, HeartHandshake, Lock, Unlock } from 'lucide-react';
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
import { formatCoins, formatDateTime } from '@/lib/utils';
import type { AdminMemberLikeRow, AdminMemberLikesSummary } from '@/types/admin';

type LikeSide = 'sent' | 'received' | 'matched';

interface Member360LikesSectionProps {
    userId: number;
    onOpenSession?: (sessionId: number) => void;
}

export function Member360LikesSection({ userId, onOpenSession }: Member360LikesSectionProps) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const [side, setSide] = useState<LikeSide>('received');
    const [page, setPage] = useState(1);

    const likesQuery = useQuery({
        queryKey: ['admin-member-likes', userId, side, page],
        queryFn: () => adminMembersApi.likes(userId, side, page),
        enabled: userId > 0,
    });

    const summary = likesQuery.data?.summary;
    const rows = likesQuery.data?.data ?? [];

    return (
        <div className="space-y-4">
            {summary ? (
                <LikeSummaryCards summary={summary} locale={locale} />
            ) : likesQuery.isLoading ? (
                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    {Array.from({ length: 4 }).map((_, i) => (
                        <Skeleton key={i} className="h-24 w-full rounded-xl" />
                    ))}
                </div>
            ) : null}

            <Card>
                <CardHeader className="flex flex-row flex-wrap items-center justify-between gap-2 space-y-0">
                    <h3 className="font-semibold">{t('admin.member360.likes.title')}</h3>
                    <div className="flex flex-wrap gap-1">
                        {(['sent', 'received', 'matched'] as const).map((tab) => (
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
                                {t(`admin.member360.likes.side.${tab}`)}
                            </Button>
                        ))}
                    </div>
                </CardHeader>
                <CardContent>
                    {likesQuery.isLoading ? (
                        <Skeleton className="h-40 w-full" />
                    ) : rows.length === 0 ? (
                        <AdminEmptyState message={t('admin.member360.likes.empty')} />
                    ) : (
                        <>
                            <AdminDataTable>
                                <AdminTableHead>
                                    <AdminTableRow>
                                        <AdminTableHeaderCell>
                                            {t('admin.member360.likes.colCounterparty')}
                                        </AdminTableHeaderCell>
                                        <AdminTableHeaderCell>
                                            {t('admin.member360.likes.colStatus')}
                                        </AdminTableHeaderCell>
                                        <AdminTableHeaderCell>
                                            {t('admin.member360.likes.colLikedAt')}
                                        </AdminTableHeaderCell>
                                        <AdminTableHeaderCell>
                                            {t('admin.member360.likes.colUnlockedAt')}
                                        </AdminTableHeaderCell>
                                        <AdminTableHeaderCell>
                                            {t('admin.member360.likes.colMatchedAt')}
                                        </AdminTableHeaderCell>
                                        <AdminTableHeaderCell>
                                            {t('admin.member360.likes.colSession')}
                                        </AdminTableHeaderCell>
                                    </AdminTableRow>
                                </AdminTableHead>
                                <AdminTableBody>
                                    {rows.map((row) => (
                                        <LikeTableRow
                                            key={row.id}
                                            row={row}
                                            onOpenSession={onOpenSession}
                                        />
                                    ))}
                                </AdminTableBody>
                            </AdminDataTable>
                            {likesQuery.data?.meta && (
                                <AdminPagination meta={likesQuery.data.meta} onPageChange={setPage} />
                            )}
                        </>
                    )}
                </CardContent>
            </Card>
        </div>
    );
}

function LikeSummaryCards({
    summary,
    locale,
}: {
    summary: AdminMemberLikesSummary;
    locale: string;
}) {
    const { t } = useTranslation();
    const freeUnlocks = Math.max(0, summary.received_unlocked - summary.received_unlocked_paid);

    return (
        <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <AdminStatCard
                title={t('admin.member360.likes.stats.sent')}
                value={formatCoins(summary.sent, locale)}
                icon={Heart}
            />
            <AdminStatCard
                title={t('admin.member360.likes.stats.received')}
                value={formatCoins(summary.received, locale)}
                subtitle={t('admin.member360.likes.stats.receivedLocked', {
                    count: formatCoins(summary.received_locked, locale),
                })}
                icon={Heart}
            />
            <AdminStatCard
                title={t('admin.member360.likes.stats.unlocked')}
                value={formatCoins(summary.received_unlocked, locale)}
                subtitle={t('admin.member360.likes.stats.unlockedBreakdown', {
                    paid: formatCoins(summary.received_unlocked_paid, locale),
                    free: formatCoins(freeUnlocks, locale),
                })}
                icon={Unlock}
            />
            <AdminStatCard
                title={t('admin.member360.likes.stats.matched')}
                value={formatCoins(summary.matched, locale)}
                icon={HeartHandshake}
            />
        </div>
    );
}

function LikeTableRow({
    row,
    onOpenSession,
}: {
    row: AdminMemberLikeRow;
    onOpenSession?: (sessionId: number) => void;
}) {
    const { locale } = useLocale();

    return (
        <AdminTableRow>
            <AdminTableCell>
                {row.counterparty ? (
                    <Link
                        to={`/admin/members/${row.counterparty.id}`}
                        className="text-brand hover:underline"
                    >
                        {row.counterparty.display_name ?? `#${row.counterparty.id}`}
                    </Link>
                ) : (
                    '—'
                )}
            </AdminTableCell>
            <AdminTableCell>
                <LikeStatusBadges row={row} />
            </AdminTableCell>
            <AdminTableCell>
                {row.created_at ? formatDateTime(row.created_at, locale) : '—'}
            </AdminTableCell>
            <AdminTableCell>
                {row.unlocked_at ? formatDateTime(row.unlocked_at, locale) : '—'}
            </AdminTableCell>
            <AdminTableCell>
                {row.matched_at ? formatDateTime(row.matched_at, locale) : '—'}
            </AdminTableCell>
            <AdminTableCell>
                {row.chat_session_id != null ? (
                    onOpenSession ? (
                        <Button
                            type="button"
                            variant="link"
                            className="h-auto p-0 text-brand"
                            onClick={() => onOpenSession(row.chat_session_id!)}
                        >
                            #{row.chat_session_id}
                        </Button>
                    ) : (
                        `#${row.chat_session_id}`
                    )
                ) : (
                    '—'
                )}
            </AdminTableCell>
        </AdminTableRow>
    );
}

function LikeStatusBadges({ row }: { row: AdminMemberLikeRow }) {
    const { t } = useTranslation();

    return (
        <div className="flex flex-wrap gap-1">
            {!row.unlocked && (
                <Badge variant="outline" className="gap-1 text-[10px]">
                    <Lock className="h-3 w-3" />
                    {t('admin.member360.likes.badge.locked')}
                </Badge>
            )}
            {row.unlocked && (
                <Badge variant="secondary" className="gap-1 text-[10px]">
                    <Unlock className="h-3 w-3" />
                    {row.unlock_kind === 'paid'
                        ? t('admin.member360.likes.badge.unlockedPaid')
                        : t('admin.member360.likes.badge.unlockedFree')}
                </Badge>
            )}
            {row.matched && (
                <Badge className="gap-1 text-[10px]">
                    <HeartHandshake className="h-3 w-3" />
                    {t('admin.member360.likes.badge.matched')}
                </Badge>
            )}
        </div>
    );
}
