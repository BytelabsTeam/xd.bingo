import { useMemo, useState } from 'react';
import { Link } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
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
import { AdminPageHeader } from '@/components/admin/AdminPageHeader';
import { AdminPagination } from '@/components/admin/AdminPagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Skeleton } from '@/components/ui/skeleton';
import { useToast } from '@/components/ui/toast';
import { useLocale } from '@/hooks/useLocale';
import { formatDateTime } from '@/lib/utils';
import type { AdminReport, ReportSort, ReportSource, ReportStatus } from '@/types/admin';

function MemberLink({
    member,
}: {
    member: { id: number; display_name: string | null } | null | undefined;
}) {
    if (!member) {
        return <span>—</span>;
    }

    return (
        <Link to={`/admin/members/${member.id}`} className="text-brand hover:underline" onClick={(e) => e.stopPropagation()}>
            {member.display_name ?? `#${member.id}`}
        </Link>
    );
}

export function AdminReportsPage() {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const { toast } = useToast();
    const queryClient = useQueryClient();

    const [page, setPage] = useState(1);
    const [status, setStatus] = useState<ReportStatus | ''>('');
    const [source, setSource] = useState<ReportSource | ''>('');
    const [sort, setSort] = useState<ReportSort>('newest');
    const [searchInput, setSearchInput] = useState('');
    const [q, setQ] = useState('');
    const [selected, setSelected] = useState<AdminReport | null>(null);

    const { data, isLoading, refetch } = useQuery({
        queryKey: ['admin-reports', page, status, source, sort, q],
        queryFn: () =>
            adminMembersApi.reports({
                status: status || undefined,
                source: source || undefined,
                sort,
                q: q || undefined,
                page,
            }),
    });

    const updateMutation = useMutation({
        mutationFn: ({ id, nextStatus }: { id: number; nextStatus: ReportStatus }) =>
            adminMembersApi.updateReport(id, { status: nextStatus }),
        onSuccess: (updated) => {
            void queryClient.invalidateQueries({ queryKey: ['admin-reports'] });
            setSelected((current) => (current?.id === updated.id ? updated : current));
            toast({ title: t('admin.reports.statusUpdated') });
        },
        onError: () => {
            toast({ title: t('admin.reports.statusUpdateFailed'), variant: 'destructive' });
        },
    });

    const statusVariant = (s: ReportStatus) => {
        if (s === 'Open') return 'destructive' as const;
        if (s === 'Reviewed') return 'success' as const;
        return 'secondary' as const;
    };

    const statusActions = useMemo(() => {
        if (!selected) {
            return [] as ReportStatus[];
        }

        return (['Open', 'Reviewed', 'Dismissed'] as ReportStatus[]).filter((s) => s !== selected.status);
    }, [selected]);

    const applySearch = () => {
        setQ(searchInput.trim());
        setPage(1);
    };

    return (
        <div>
            <AdminPageHeader
                title={t('admin.reports.title')}
                description={t('admin.reports.description')}
                actions={
                    <Button variant="outline" size="sm" onClick={() => void refetch()}>
                        {t('common.refresh')}
                    </Button>
                }
            />

            <div className="mb-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <Select
                    value={status || 'all'}
                    onValueChange={(v) => {
                        setStatus(v === 'all' ? '' : (v as ReportStatus));
                        setPage(1);
                    }}
                >
                    <SelectTrigger>
                        <SelectValue placeholder={t('admin.reports.statusFilter')} />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">{t('admin.reports.allStatuses')}</SelectItem>
                        <SelectItem value="Open">{t('admin.reportStatus.Open')}</SelectItem>
                        <SelectItem value="Reviewed">{t('admin.reportStatus.Reviewed')}</SelectItem>
                        <SelectItem value="Dismissed">{t('admin.reportStatus.Dismissed')}</SelectItem>
                    </SelectContent>
                </Select>

                <Select
                    value={source || 'all'}
                    onValueChange={(v) => {
                        setSource(v === 'all' ? '' : (v as ReportSource));
                        setPage(1);
                    }}
                >
                    <SelectTrigger>
                        <SelectValue placeholder={t('admin.reports.sourceFilter')} />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">{t('admin.reports.allSources')}</SelectItem>
                        <SelectItem value="Discovery">{t('admin.reportSource.Discovery')}</SelectItem>
                        <SelectItem value="Chat">{t('admin.reportSource.Chat')}</SelectItem>
                        <SelectItem value="AnonymousLink">{t('admin.reportSource.AnonymousLink')}</SelectItem>
                    </SelectContent>
                </Select>

                <Select
                    value={sort}
                    onValueChange={(v) => {
                        setSort(v as ReportSort);
                        setPage(1);
                    }}
                >
                    <SelectTrigger>
                        <SelectValue placeholder={t('admin.reports.sortLabel')} />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="newest">{t('admin.reports.sortNewest')}</SelectItem>
                        <SelectItem value="oldest">{t('admin.reports.sortOldest')}</SelectItem>
                    </SelectContent>
                </Select>

                <form
                    className="flex gap-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        applySearch();
                    }}
                >
                    <Input
                        value={searchInput}
                        onChange={(e) => setSearchInput(e.target.value)}
                        placeholder={t('admin.reports.searchPlaceholder')}
                    />
                    <Button type="submit" variant="outline" size="sm">
                        {t('common.search')}
                    </Button>
                </form>
            </div>

            {isLoading ? (
                <Skeleton className="h-64 w-full rounded-xl" />
            ) : !data?.data.length ? (
                <AdminEmptyState message={t('admin.reports.noResults')} />
            ) : (
                <>
                    <AdminDataTable>
                        <AdminTableHead>
                            <AdminTableHeaderCell>{t('admin.reports.colReporter')}</AdminTableHeaderCell>
                            <AdminTableHeaderCell>{t('admin.reports.colReported')}</AdminTableHeaderCell>
                            <AdminTableHeaderCell>{t('admin.reports.colSource')}</AdminTableHeaderCell>
                            <AdminTableHeaderCell>{t('admin.reports.colReason')}</AdminTableHeaderCell>
                            <AdminTableHeaderCell>{t('admin.reports.colStatus')}</AdminTableHeaderCell>
                            <AdminTableHeaderCell>{t('admin.reports.colDate')}</AdminTableHeaderCell>
                            <AdminTableHeaderCell>{t('common.actions')}</AdminTableHeaderCell>
                        </AdminTableHead>
                        <AdminTableBody>
                            {data.data.map((report) => (
                                <AdminTableRow
                                    key={report.id}
                                    onClick={() => setSelected(report)}
                                >
                                    <AdminTableCell>
                                        <MemberLink member={report.reporter} />
                                    </AdminTableCell>
                                    <AdminTableCell>
                                        <MemberLink member={report.reported_user} />
                                    </AdminTableCell>
                                    <AdminTableCell>
                                        {t(`admin.reportSource.${report.source}`, {
                                            defaultValue: report.source,
                                        })}
                                    </AdminTableCell>
                                    <AdminTableCell className="max-w-xs truncate">
                                        {report.reason ?? '—'}
                                    </AdminTableCell>
                                    <AdminTableCell>
                                        <Badge variant={statusVariant(report.status)}>
                                            {t(`admin.reportStatus.${report.status}`)}
                                        </Badge>
                                    </AdminTableCell>
                                    <AdminTableCell className="text-muted-foreground">
                                        {formatDateTime(report.created_at, locale)}
                                    </AdminTableCell>
                                    <AdminTableCell>
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            onClick={(e) => {
                                                e.stopPropagation();
                                                setSelected(report);
                                            }}
                                        >
                                            {t('admin.reports.viewDetails')}
                                        </Button>
                                    </AdminTableCell>
                                </AdminTableRow>
                            ))}
                        </AdminTableBody>
                    </AdminDataTable>
                    {data.meta && <AdminPagination meta={data.meta} onPageChange={setPage} />}
                </>
            )}

            <Dialog open={selected !== null} onOpenChange={(open) => !open && setSelected(null)}>
                <DialogContent className="max-w-lg">
                    {selected && (
                        <>
                            <DialogHeader>
                                <DialogTitle>
                                    {t('admin.reports.detailTitle', { id: selected.id })}
                                </DialogTitle>
                            </DialogHeader>

                            <div className="space-y-4 text-sm">
                                <div className="grid gap-3 sm:grid-cols-2">
                                    <div>
                                        <div className="text-muted-foreground">{t('admin.reports.colReporter')}</div>
                                        <div className="mt-1 font-medium">
                                            <MemberLink member={selected.reporter} />
                                        </div>
                                    </div>
                                    <div>
                                        <div className="text-muted-foreground">{t('admin.reports.colReported')}</div>
                                        <div className="mt-1 font-medium">
                                            <MemberLink member={selected.reported_user} />
                                        </div>
                                    </div>
                                    <div>
                                        <div className="text-muted-foreground">{t('admin.reports.colSource')}</div>
                                        <div className="mt-1">
                                            {t(`admin.reportSource.${selected.source}`, {
                                                defaultValue: selected.source,
                                            })}
                                        </div>
                                    </div>
                                    <div>
                                        <div className="text-muted-foreground">{t('admin.reports.colStatus')}</div>
                                        <div className="mt-1">
                                            <Badge variant={statusVariant(selected.status)}>
                                                {t(`admin.reportStatus.${selected.status}`)}
                                            </Badge>
                                        </div>
                                    </div>
                                    <div>
                                        <div className="text-muted-foreground">{t('admin.reports.colDate')}</div>
                                        <div className="mt-1">{formatDateTime(selected.created_at, locale)}</div>
                                    </div>
                                    {selected.updated_at && (
                                        <div>
                                            <div className="text-muted-foreground">
                                                {t('admin.reports.colUpdated')}
                                            </div>
                                            <div className="mt-1">
                                                {formatDateTime(selected.updated_at, locale)}
                                            </div>
                                        </div>
                                    )}
                                </div>

                                <div>
                                    <div className="text-muted-foreground">{t('admin.reports.colReason')}</div>
                                    <p className="mt-1 whitespace-pre-wrap break-words rounded-xl border border-border bg-muted/30 p-3">
                                        {selected.reason?.trim() ? selected.reason : '—'}
                                    </p>
                                </div>

                                <div>
                                    <div className="mb-2 text-muted-foreground">
                                        {t('admin.reports.changeStatus')}
                                    </div>
                                    <div className="flex flex-wrap gap-2">
                                        {statusActions.map((nextStatus) => (
                                            <Button
                                                key={nextStatus}
                                                size="sm"
                                                variant={nextStatus === 'Dismissed' ? 'outline' : 'default'}
                                                disabled={updateMutation.isPending}
                                                onClick={() =>
                                                    updateMutation.mutate({
                                                        id: selected.id,
                                                        nextStatus,
                                                    })
                                                }
                                            >
                                                {t(`admin.reports.markAs.${nextStatus}`)}
                                            </Button>
                                        ))}
                                    </div>
                                </div>
                            </div>

                            <DialogFooter>
                                <Button variant="outline" onClick={() => setSelected(null)}>
                                    {t('common.close')}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </DialogContent>
            </Dialog>
        </div>
    );
}
