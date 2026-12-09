import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useQuery } from '@tanstack/react-query';
import { Link } from 'react-router-dom';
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
import { Ban, Shield, ShieldAlert } from 'lucide-react';

interface Member360TrustTabProps {
    userId: number;
}

export function Member360TrustTab({ userId }: Member360TrustTabProps) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const [side, setSide] = useState<'filed' | 'received'>('received');
    const [page, setPage] = useState(1);

    const insightsQuery = useQuery({
        queryKey: ['admin-member-insights-trust', userId],
        queryFn: () => adminMembersApi.insightsTrust(userId),
        enabled: userId > 0,
    });

    const trust = insightsQuery.data?.trust;

    const { data, isLoading } = useQuery({
        queryKey: ['admin-member-reports', userId, side, page],
        queryFn: () => adminMembersApi.memberReports(userId, side, page),
        enabled: userId > 0,
    });

    if (insightsQuery.isLoading && !trust) {
        return <Skeleton className="h-96 w-full rounded-xl" />;
    }

    if (!trust) {
        return <AdminEmptyState message={t('common.error')} />;
    }

    return (
        <div className="space-y-6">
            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
                <AdminStatCard
                    title={t('admin.member360.trust.reportsReceived')}
                    value={trust.reports_received_count}
                    icon={ShieldAlert}
                    iconClassName="text-red-600 bg-red-500/10"
                />
                <AdminStatCard
                    title={t('admin.member360.trust.reportsFiled')}
                    value={trust.reports_filed_count}
                    icon={Shield}
                />
                <AdminStatCard
                    title={t('admin.member360.trust.openReports')}
                    value={trust.open_reports_count}
                    icon={ShieldAlert}
                />
                <AdminStatCard
                    title={t('admin.member360.trust.blocksGiven')}
                    value={trust.blocks_given_count}
                    icon={Ban}
                />
                <AdminStatCard
                    title={t('admin.member360.trust.blocksReceived')}
                    value={trust.blocks_received_count}
                    icon={Ban}
                    iconClassName="text-amber-600 bg-amber-500/15"
                />
            </div>

            <Card>
                <CardHeader className="flex flex-row flex-wrap items-center justify-between gap-3">
                    <h3 className="font-semibold">{t('admin.member360.trust.reportsTable')}</h3>
                    <div className="flex gap-2">
                        <Button
                            variant={side === 'received' ? 'default' : 'outline'}
                            size="sm"
                            onClick={() => {
                                setSide('received');
                                setPage(1);
                            }}
                        >
                            {t('admin.member360.trust.received')}
                        </Button>
                        <Button
                            variant={side === 'filed' ? 'default' : 'outline'}
                            size="sm"
                            onClick={() => {
                                setSide('filed');
                                setPage(1);
                            }}
                        >
                            {t('admin.member360.trust.filed')}
                        </Button>
                    </div>
                </CardHeader>
                <CardContent>
                    {isLoading ? (
                        <Skeleton className="h-48 w-full" />
                    ) : !data?.data.length ? (
                        <AdminEmptyState message={t('admin.reports.noResults')} />
                    ) : (
                        <>
                            <AdminDataTable>
                                <AdminTableHead>
                                    <AdminTableRow>
                                        <AdminTableHeaderCell>
                                            {side === 'filed'
                                                ? t('admin.reports.colReported')
                                                : t('admin.reports.colReporter')}
                                        </AdminTableHeaderCell>
                                        <AdminTableHeaderCell>{t('admin.reports.colSource')}</AdminTableHeaderCell>
                                        <AdminTableHeaderCell>{t('admin.reports.colReason')}</AdminTableHeaderCell>
                                        <AdminTableHeaderCell>{t('admin.reports.colStatus')}</AdminTableHeaderCell>
                                        <AdminTableHeaderCell>{t('admin.reports.colDate')}</AdminTableHeaderCell>
                                    </AdminTableRow>
                                </AdminTableHead>
                                <AdminTableBody>
                                    {data.data.map((report) => {
                                        const other =
                                            side === 'filed' ? report.reported_user : report.reporter;
                                        return (
                                            <AdminTableRow key={report.id}>
                                                <AdminTableCell>
                                                    {other ? (
                                                        <Link
                                                            to={`/admin/members/${other.id}`}
                                                            className="text-brand hover:underline"
                                                        >
                                                            {other.display_name ?? `#${other.id}`}
                                                        </Link>
                                                    ) : (
                                                        '—'
                                                    )}
                                                </AdminTableCell>
                                                <AdminTableCell>{report.source}</AdminTableCell>
                                                <AdminTableCell className="max-w-xs truncate">
                                                    {report.reason ?? '—'}
                                                </AdminTableCell>
                                                <AdminTableCell>
                                                    <Badge
                                                        variant={
                                                            report.status === 'Open' ? 'destructive' : 'secondary'
                                                        }
                                                    >
                                                        {t(`admin.reportStatus.${report.status}`)}
                                                    </Badge>
                                                </AdminTableCell>
                                                <AdminTableCell>{formatDateTime(report.created_at, locale)}</AdminTableCell>
                                            </AdminTableRow>
                                        );
                                    })}
                                </AdminTableBody>
                            </AdminDataTable>
                            {data.meta && <AdminPagination meta={data.meta} onPageChange={setPage} />}
                        </>
                    )}
                </CardContent>
            </Card>
        </div>
    );
}
