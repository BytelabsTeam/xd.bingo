import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { adminAnalyticsApi } from '@/api/admin/analytics';
import { AdminPageHeader } from '@/components/admin/AdminPageHeader';
import {
    AdminDataTable,
    AdminEmptyState,
    AdminTableBody,
    AdminTableCell,
    AdminTableHead,
    AdminTableHeaderCell,
    AdminTableRow,
} from '@/components/admin/AdminDataTable';
import { AnalyticsCacheBanner } from '@/components/admin/member-analytics/AnalyticsCacheBanner';
import { LeaderboardPodium } from '@/components/admin/member-leaderboard/LeaderboardPodium';
import { LeaderboardSummaryDialog } from '@/components/admin/member-leaderboard/LeaderboardSummaryDialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { UserDisplayName } from '@/components/ui/verified-badge';
import type {
    AdminMemberLeaderboardEntry,
    AdminMemberLeaderboardRange,
} from '@/types/admin';

const RANGES: AdminMemberLeaderboardRange[] = ['today', 'last_7d', 'last_30d', 'all'];

export function AdminMemberLeaderboardPage() {
    const { t } = useTranslation();
    const queryClient = useQueryClient();
    const [range, setRange] = useState<AdminMemberLeaderboardRange>('last_7d');
    const [selected, setSelected] = useState<AdminMemberLeaderboardEntry | null>(null);

    const queryKey = ['admin-member-leaderboard', range] as const;

    const { data, isLoading, isError, refetch } = useQuery({
        queryKey,
        queryFn: () => adminAnalyticsApi.leaderboard(range),
        staleTime: 5 * 60 * 1000,
    });

    const refreshMutation = useMutation({
        mutationFn: () => adminAnalyticsApi.refreshLeaderboard(range),
        onSuccess: (fresh) => {
            queryClient.setQueryData(queryKey, fresh);
        },
    });

    const entries = data?.entries ?? [];

    return (
        <div className="space-y-6">
            <AdminPageHeader
                title={t('admin.memberLeaderboard.title')}
                description={t('admin.memberLeaderboard.description')}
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

            <div className="flex flex-wrap gap-2">
                {RANGES.map((key) => (
                    <Button
                        key={key}
                        size="sm"
                        variant={range === key ? 'default' : 'outline'}
                        onClick={() => setRange(key)}
                    >
                        {t(`admin.memberLeaderboard.ranges.${key}`)}
                    </Button>
                ))}
            </div>

            {isLoading ? (
                <div className="space-y-4">
                    <Skeleton className="h-40 w-full" />
                    <Skeleton className="h-64 w-full" />
                </div>
            ) : isError ? (
                <AdminEmptyState message={t('admin.memberLeaderboard.loadError')} />
            ) : entries.length === 0 ? (
                <AdminEmptyState message={t('admin.memberLeaderboard.empty')} />
            ) : (
                <>
                    <LeaderboardPodium entries={entries} onSelect={setSelected} />

                    <AdminDataTable>
                        <AdminTableHead>
                            <AdminTableHeaderCell>
                                {t('admin.memberLeaderboard.columns.rank')}
                            </AdminTableHeaderCell>
                            <AdminTableHeaderCell>
                                {t('admin.memberLeaderboard.columns.member')}
                            </AdminTableHeaderCell>
                            <AdminTableHeaderCell>
                                {t('admin.memberLeaderboard.columns.score')}
                            </AdminTableHeaderCell>
                            <AdminTableHeaderCell>
                                {t('admin.memberLeaderboard.columns.messages')}
                            </AdminTableHeaderCell>
                            <AdminTableHeaderCell>
                                {t('admin.memberLeaderboard.columns.likes')}
                            </AdminTableHeaderCell>
                            <AdminTableHeaderCell>
                                {t('admin.memberLeaderboard.columns.matches')}
                            </AdminTableHeaderCell>
                            <AdminTableHeaderCell>
                                {t('admin.memberLeaderboard.columns.signal')}
                            </AdminTableHeaderCell>
                        </AdminTableHead>
                        <AdminTableBody>
                            {entries.map((entry) => (
                                <AdminTableRow key={entry.member.id} onClick={() => setSelected(entry)}>
                                    <AdminTableCell className="font-semibold">
                                        #{entry.rank}
                                    </AdminTableCell>
                                    <AdminTableCell>
                                        <div className="flex items-center gap-2">
                                            {entry.member.avatar_url ? (
                                                <img
                                                    src={entry.member.avatar_url}
                                                    alt=""
                                                    className="h-8 w-8 rounded-full object-cover"
                                                />
                                            ) : (
                                                <div className="flex h-8 w-8 items-center justify-center rounded-full bg-muted text-xs font-semibold text-muted-foreground">
                                                    {(entry.member.display_name ?? '?').slice(0, 1)}
                                                </div>
                                            )}
                                            <UserDisplayName verified={entry.member.is_verified}>
                                                {entry.member.display_name ?? `#${entry.member.id}`}
                                            </UserDisplayName>
                                        </div>
                                    </AdminTableCell>
                                    <AdminTableCell className="font-semibold">
                                        {entry.score.toLocaleString()}
                                    </AdminTableCell>
                                    <AdminTableCell>
                                        {entry.metrics.messages_sent.toLocaleString()} /{' '}
                                        {entry.metrics.messages_received.toLocaleString()}
                                    </AdminTableCell>
                                    <AdminTableCell>
                                        {entry.metrics.likes_given.toLocaleString()} /{' '}
                                        {entry.metrics.likes_received.toLocaleString()}
                                    </AdminTableCell>
                                    <AdminTableCell>
                                        {entry.metrics.matches.toLocaleString()}
                                    </AdminTableCell>
                                    <AdminTableCell>
                                        <Badge variant="secondary">
                                            {t(
                                                `admin.memberLeaderboard.signals.${entry.primary_signal}`,
                                            )}
                                        </Badge>
                                    </AdminTableCell>
                                </AdminTableRow>
                            ))}
                        </AdminTableBody>
                    </AdminDataTable>
                </>
            )}

            <LeaderboardSummaryDialog
                entry={selected}
                weights={data?.weights ?? null}
                open={selected !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setSelected(null);
                    }
                }}
            />
        </div>
    );
}
