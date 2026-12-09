import { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Check, FlaskConical, Loader2, ScanSearch, Trash2, Unlock, MessageSquare } from 'lucide-react';
import { adminMembersApi } from '@/api/admin/members';
import { AdminBetaUsersDialog } from '@/components/admin/AdminBetaUsersDialog';
import { AdminDeleteMemberDialog } from '@/components/admin/AdminDeleteMemberDialog';
import { AdminSendMessageDialog } from '@/components/admin/AdminSendMessageDialog';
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
import { UserDisplayName, VerifiedBadge } from '@/components/ui/verified-badge';
import { isVerifiedMember } from '@/lib/verification';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Skeleton } from '@/components/ui/skeleton';
import { useToast } from '@/components/ui/toast';
import { useLocale } from '@/hooks/useLocale';
import { resolveApiErrorMessage } from '@/lib/resolve-api-error';
import { formatDateTime } from '@/lib/utils';
import type { Platform } from '@/types/api';

type ScanRow = {
    id: number;
    display_name: string;
    draft: string;
    saved: boolean;
    saving: boolean;
};

export function AdminMembersPage() {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const { toast } = useToast();
    const navigate = useNavigate();
    const queryClient = useQueryClient();

    const [page, setPage] = useState(1);
    const [q, setQ] = useState('');
    const [searchQ, setSearchQ] = useState('');
    const [memberId, setMemberId] = useState('');
    const [platform, setPlatform] = useState<Platform | ''>('');
    const [externalUserId, setExternalUserId] = useState('');
    const [deleteTarget, setDeleteTarget] = useState<{ id: number; name: string | null } | null>(null);
    const [messageTarget, setMessageTarget] = useState<{ id: number; name: string | null } | null>(null);
    const [allowingTagRestartId, setAllowingTagRestartId] = useState<number | null>(null);

    const [scanOpen, setScanOpen] = useState(false);
    const [scanLoading, setScanLoading] = useState(false);
    const [scanRows, setScanRows] = useState<ScanRow[]>([]);
    const [scanTotal, setScanTotal] = useState(0);
    const [betaOpen, setBetaOpen] = useState(false);

    const { data, isLoading, isError, refetch } = useQuery({
        queryKey: ['admin-members', page, searchQ, memberId, platform, externalUserId],
        queryFn: () =>
            adminMembersApi.search({
                page,
                q: searchQ || undefined,
                id: memberId ? Number(memberId) : undefined,
                platform: platform || undefined,
                external_user_id: externalUserId || undefined,
            }),
    });

    const handleSearch = (e: React.FormEvent) => {
        e.preventDefault();
        setSearchQ(q);
        setPage(1);
    };

    const handleAllowTagRestart = async (memberId: number) => {
        setAllowingTagRestartId(memberId);
        try {
            await adminMembersApi.allowOnboardingTagRestart(memberId);
            toast({ title: t('admin.member360.onboarding.allowRestartSuccess') });
            await queryClient.invalidateQueries({ queryKey: ['admin-members'] });
        } catch (err) {
            toast({
                title: t('common.error'),
                description: resolveApiErrorMessage(err, t),
                variant: 'destructive',
            });
        } finally {
            setAllowingTagRestartId(null);
        }
    };

    const handleScanDisplayNames = async () => {
        setScanLoading(true);
        try {
            const result = await adminMembersApi.scanDisplayNames();
            setScanRows(
                result.items.map((item) => ({
                    id: item.id,
                    display_name: item.display_name,
                    draft: item.display_name,
                    saved: false,
                    saving: false,
                })),
            );
            setScanTotal(result.total);
            setScanOpen(true);
        } catch (err) {
            toast({
                title: t('common.error'),
                description: resolveApiErrorMessage(err, t),
                variant: 'destructive',
            });
        } finally {
            setScanLoading(false);
        }
    };

    const handleSaveScanRow = async (userId: number) => {
        const row = scanRows.find((r) => r.id === userId);
        if (!row) return;

        setScanRows((prev) =>
            prev.map((r) => (r.id === userId ? { ...r, saving: true } : r)),
        );

        try {
            const updated = await adminMembersApi.updateDisplayName(userId, row.draft.trim());
            setScanRows((prev) =>
                prev.map((r) =>
                    r.id === userId
                        ? {
                              ...r,
                              display_name: updated.display_name,
                              draft: updated.display_name,
                              saved: true,
                              saving: false,
                          }
                        : r,
                ),
            );
            toast({ title: t('admin.members.displayNameScan.saved') });
            await queryClient.invalidateQueries({ queryKey: ['admin-members'] });
        } catch (err) {
            setScanRows((prev) =>
                prev.map((r) => (r.id === userId ? { ...r, saving: false } : r)),
            );
            toast({
                title: t('common.error'),
                description: resolveApiErrorMessage(err, t),
                variant: 'destructive',
            });
        }
    };

    const accountStatusVariant = (status: string) => {
        if (status === 'Active') return 'success' as const;
        if (status === 'Suspended') return 'secondary' as const;
        if (status === 'Deleted') return 'outline' as const;
        return 'destructive' as const;
    };

    return (
        <div>
            <AdminPageHeader
                title={t('admin.members.title')}
                description={t('admin.members.description')}
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() => setBetaOpen(true)}
                        >
                            <FlaskConical className="h-4 w-4" />
                            {t('admin.betaUsers.title')}
                        </Button>
                        <Button
                            variant="outline"
                            size="sm"
                            disabled={scanLoading}
                            onClick={() => void handleScanDisplayNames()}
                        >
                            {scanLoading ? (
                                <Loader2 className="h-4 w-4 animate-spin" />
                            ) : (
                                <ScanSearch className="h-4 w-4" />
                            )}
                            {t('admin.members.displayNameScan.button')}
                        </Button>
                        <Button variant="outline" size="sm" onClick={() => void refetch()}>
                            {t('common.refresh')}
                        </Button>
                    </div>
                }
            />

            <form onSubmit={handleSearch} className="mb-6 grid gap-3 rounded-xl border border-border bg-card p-4 sm:grid-cols-2 lg:grid-cols-4">
                <Input
                    placeholder={t('admin.members.searchPlaceholder')}
                    value={q}
                    onChange={(e) => setQ(e.target.value)}
                />
                <Input
                    placeholder={t('admin.members.idPlaceholder')}
                    value={memberId}
                    onChange={(e) => {
                        setMemberId(e.target.value);
                        setPage(1);
                    }}
                    type="number"
                />
                <Select
                    value={platform || 'all'}
                    onValueChange={(v) => {
                        setPlatform(v === 'all' ? '' : (v as Platform));
                        setPage(1);
                    }}
                >
                    <SelectTrigger>
                        <SelectValue placeholder={t('admin.members.platformFilter')} />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">{t('admin.members.allPlatforms')}</SelectItem>
                        <SelectItem value="Bale">Bale</SelectItem>
                        <SelectItem value="Telegram">Telegram</SelectItem>
                        <SelectItem value="Web">Web</SelectItem>
                    </SelectContent>
                </Select>
                <div className="flex gap-2 sm:col-span-2 lg:col-span-1">
                    <Input
                        placeholder={t('admin.members.externalIdPlaceholder')}
                        value={externalUserId}
                        onChange={(e) => {
                            setExternalUserId(e.target.value);
                            setPage(1);
                        }}
                        className="flex-1"
                    />
                    <Button type="submit">{t('admin.members.search')}</Button>
                </div>
            </form>

            {isError && (
                <div className="mb-4 rounded-lg border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm text-red-700">
                    {t('common.error')}
                </div>
            )}

            {isLoading ? (
                <Skeleton className="h-64 w-full rounded-xl" />
            ) : !data?.data.length ? (
                <AdminEmptyState message={t('admin.members.noResults')} />
            ) : (
                <>
                    <AdminDataTable>
                        <AdminTableHead>
                            <AdminTableHeaderCell>{t('admin.members.colName')}</AdminTableHeaderCell>
                            <AdminTableHeaderCell>{t('admin.members.colUsername')}</AdminTableHeaderCell>
                            <AdminTableHeaderCell>{t('admin.members.colStatus')}</AdminTableHeaderCell>
                            <AdminTableHeaderCell>{t('admin.members.colVerification')}</AdminTableHeaderCell>
                            <AdminTableHeaderCell>{t('admin.members.colPlan')}</AdminTableHeaderCell>
                            <AdminTableHeaderCell>{t('admin.members.colPlatform')}</AdminTableHeaderCell>
                            <AdminTableHeaderCell>{t('admin.members.colLastActive')}</AdminTableHeaderCell>
                            <AdminTableHeaderCell>{t('admin.members.colActions')}</AdminTableHeaderCell>
                        </AdminTableHead>
                        <AdminTableBody>
                            {data.data.map((member) => (
                                <AdminTableRow
                                    key={member.id}
                                    onClick={() => navigate(`/admin/members/${member.id}`)}
                                >
                                    <AdminTableCell className="font-medium">
                                        <UserDisplayName
                                            verified={isVerifiedMember(member.verification_status)}
                                        >
                                            {member.display_name ?? `#${member.id}`}
                                        </UserDisplayName>
                                    </AdminTableCell>
                                    <AdminTableCell className="font-mono text-muted-foreground">
                                        {member.telegram_username ?? ''}
                                    </AdminTableCell>
                                    <AdminTableCell>
                                        <Badge variant={accountStatusVariant(member.account_status)}>
                                            {t(`admin.accountStatus.${member.account_status}`)}
                                        </Badge>
                                    </AdminTableCell>
                                    <AdminTableCell>
                                        {isVerifiedMember(member.verification_status) ? (
                                            <VerifiedBadge size="md" />
                                        ) : (
                                            '—'
                                        )}
                                    </AdminTableCell>
                                    <AdminTableCell>
                                        {member.current_plan?.name ?? 'Free'}
                                    </AdminTableCell>
                                    <AdminTableCell>{member.active_platform ?? '—'}</AdminTableCell>
                                    <AdminTableCell className="text-muted-foreground">
                                        {member.last_active_at
                                            ? formatDateTime(member.last_active_at, locale)
                                            : '—'}
                                    </AdminTableCell>
                                    <AdminTableCell>
                                        <div className="flex flex-wrap items-center gap-1">
                                            {member.account_status !== 'Deleted' && (
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    onClick={(e) => {
                                                        e.stopPropagation();
                                                        setMessageTarget({
                                                            id: member.id,
                                                            name: member.display_name,
                                                        });
                                                    }}
                                                >
                                                    <MessageSquare className="h-4 w-4" />
                                                    {t('admin.members.sendMessage')}
                                                </Button>
                                            )}
                                            {member.onboarding_tag_restart_used_at && (
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    disabled={allowingTagRestartId === member.id}
                                                    onClick={(e) => {
                                                        e.stopPropagation();
                                                        void handleAllowTagRestart(member.id);
                                                    }}
                                                >
                                                    <Unlock className="h-4 w-4" />
                                                    {t('admin.members.allowTagRestart')}
                                                </Button>
                                            )}
                                            {member.account_status !== 'Deleted' && (
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    className="text-destructive hover:text-destructive"
                                                    onClick={(e) => {
                                                        e.stopPropagation();
                                                        setDeleteTarget({
                                                            id: member.id,
                                                            name: member.display_name,
                                                        });
                                                    }}
                                                >
                                                    <Trash2 className="h-4 w-4" />
                                                    {t('admin.members.delete')}
                                                </Button>
                                            )}
                                        </div>
                                    </AdminTableCell>
                                </AdminTableRow>
                            ))}
                        </AdminTableBody>
                    </AdminDataTable>
                    {data.meta && <AdminPagination meta={data.meta} onPageChange={setPage} />}
                </>
            )}

            <Dialog open={scanOpen} onOpenChange={setScanOpen}>
                <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                    <DialogHeader>
                        <DialogTitle>{t('admin.members.displayNameScan.title')}</DialogTitle>
                        <DialogDescription>
                            {t('admin.members.displayNameScan.description', { count: String(scanTotal) })}
                        </DialogDescription>
                    </DialogHeader>

                    {scanRows.length === 0 ? (
                        <p className="py-6 text-center text-sm text-muted-foreground">
                            {t('admin.members.displayNameScan.empty')}
                        </p>
                    ) : (
                        <div className="space-y-3">
                            {scanRows.map((row) => (
                                <div
                                    key={row.id}
                                    className="flex flex-col gap-2 rounded-lg border border-border p-3 sm:flex-row sm:items-center"
                                >
                                    <div className="w-16 shrink-0 font-mono text-xs text-muted-foreground">
                                        #{row.id}
                                    </div>
                                    <Input
                                        value={row.draft}
                                        onChange={(e) =>
                                            setScanRows((prev) =>
                                                prev.map((r) =>
                                                    r.id === row.id
                                                        ? { ...r, draft: e.target.value, saved: false }
                                                        : r,
                                                ),
                                            )
                                        }
                                        className="flex-1"
                                        maxLength={255}
                                    />
                                    <div className="flex items-center gap-2">
                                        {row.saved && (
                                            <Check
                                                className="h-5 w-5 text-green-600"
                                                aria-label={t('admin.members.displayNameScan.fixed')}
                                            />
                                        )}
                                        <Button
                                            size="sm"
                                            disabled={row.saving || row.draft.trim() === ''}
                                            onClick={() => void handleSaveScanRow(row.id)}
                                        >
                                            {row.saving ? (
                                                <Loader2 className="h-4 w-4 animate-spin" />
                                            ) : null}
                                            {t('admin.members.displayNameScan.save')}
                                        </Button>
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}

                    <DialogFooter>
                        <Button variant="outline" onClick={() => setScanOpen(false)}>
                            {t('common.close')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <AdminDeleteMemberDialog
                open={deleteTarget !== null}
                onOpenChange={(open) => !open && setDeleteTarget(null)}
                memberId={deleteTarget?.id ?? null}
                memberName={deleteTarget?.name}
                onDeleted={() => {
                    void queryClient.invalidateQueries({ queryKey: ['admin-members'] });
                    void refetch();
                }}
            />

            <AdminSendMessageDialog
                open={messageTarget !== null}
                onOpenChange={(open) => !open && setMessageTarget(null)}
                memberId={messageTarget?.id ?? null}
                memberName={messageTarget?.name}
            />

            <AdminBetaUsersDialog open={betaOpen} onOpenChange={setBetaOpen} />
        </div>
    );
}
