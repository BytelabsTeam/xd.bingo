import { useEffect, useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useNavigate } from 'react-router-dom';
import { Plus, Trash2 } from 'lucide-react';
import { adminAdminsApi } from '@/api/admin/admins';
import { adminMembersApi } from '@/api/admin/members';
import { accountApi } from '@/api/account';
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
import { Skeleton } from '@/components/ui/skeleton';
import { useToast } from '@/components/ui/toast';
import { useAuth } from '@/hooks/useAuth';
import { clearAuth } from '@/lib/auth';
import { resolveApiErrorMessage } from '@/lib/resolve-api-error';
import type { AdminAdmin, AdminMemberSummary } from '@/types/admin';

export function AdminAdminsPage() {
    const { t } = useTranslation();
    const { toast } = useToast();
    const { member } = useAuth();
    const navigate = useNavigate();
    const queryClient = useQueryClient();

    const [page, setPage] = useState(1);
    const [search, setSearch] = useState('');
    const [searchInput, setSearchInput] = useState('');
    const [addOpen, setAddOpen] = useState(false);
    const [pickerQuery, setPickerQuery] = useState('');
    const [debouncedPickerQuery, setDebouncedPickerQuery] = useState('');
    const [selectedMember, setSelectedMember] = useState<AdminMemberSummary | null>(null);
    const [revokeTarget, setRevokeTarget] = useState<AdminAdmin | null>(null);

    useEffect(() => {
        const timer = window.setTimeout(() => setDebouncedPickerQuery(pickerQuery.trim()), 300);
        return () => window.clearTimeout(timer);
    }, [pickerQuery]);

    const { data, isLoading, refetch } = useQuery({
        queryKey: ['admin-admins', page, search],
        queryFn: () =>
            adminAdminsApi.list({
                page,
                q: search || undefined,
                per_page: 20,
            }),
    });

    const { data: pickerResults, isFetching: pickerFetching } = useQuery({
        queryKey: ['admin-admins-picker', debouncedPickerQuery],
        queryFn: () =>
            adminMembersApi.search({
                q: debouncedPickerQuery || undefined,
                per_page: 8,
            }),
        enabled: addOpen && debouncedPickerQuery.length >= 2,
    });

    const grantMutation = useMutation({
        mutationFn: (userId: number) => adminAdminsApi.grant(userId),
        onSuccess: () => {
            toast({ title: t('admin.admins.granted') });
            setAddOpen(false);
            setSelectedMember(null);
            setPickerQuery('');
            void queryClient.invalidateQueries({ queryKey: ['admin-admins'] });
        },
        onError: (err) => {
            toast({ title: resolveApiErrorMessage(err, t), variant: 'destructive' });
        },
    });

    const revokeMutation = useMutation({
        mutationFn: (userId: number) => adminAdminsApi.revoke(userId),
        onSuccess: async (result) => {
            setRevokeTarget(null);
            if (result.self_revoked) {
                toast({ title: t('admin.admins.selfRevoked') });
                try {
                    await accountApi.logout();
                } catch {
                    // Tokens may already be revoked server-side.
                } finally {
                    clearAuth();
                    queryClient.clear();
                    navigate('/admin/login', { replace: true });
                }
                return;
            }
            toast({ title: t('admin.admins.revoked') });
            void queryClient.invalidateQueries({ queryKey: ['admin-admins'] });
        },
        onError: (err) => {
            toast({ title: resolveApiErrorMessage(err, t), variant: 'destructive' });
        },
    });

    const admins = data?.data ?? [];
    const meta = data?.meta;
    const existingIds = useMemo(() => new Set(admins.map((a) => a.id)), [admins]);
    const candidates = (pickerResults?.data ?? []).filter((m) => !existingIds.has(m.id));

    return (
        <div>
            <AdminPageHeader
                title={t('admin.admins.title')}
                description={t('admin.admins.description')}
                actions={
                    <div className="flex flex-wrap gap-2">
                        <Button variant="outline" size="sm" onClick={() => void refetch()}>
                            {t('common.refresh')}
                        </Button>
                        <Button size="sm" onClick={() => setAddOpen(true)}>
                            <Plus className="me-1 h-4 w-4" />
                            {t('admin.admins.add')}
                        </Button>
                    </div>
                }
            />

            <form
                className="mb-4 flex flex-wrap gap-2"
                onSubmit={(e) => {
                    e.preventDefault();
                    setPage(1);
                    setSearch(searchInput.trim());
                }}
            >
                <Input
                    value={searchInput}
                    onChange={(e) => setSearchInput(e.target.value)}
                    placeholder={t('admin.admins.searchPlaceholder')}
                    className="max-w-sm"
                />
                <Button type="submit" variant="secondary">
                    {t('common.search')}
                </Button>
            </form>

            {isLoading ? (
                <div className="space-y-3">
                    <Skeleton className="h-10 w-full" />
                    <Skeleton className="h-32 w-full" />
                </div>
            ) : admins.length === 0 ? (
                <AdminEmptyState message={t('admin.admins.empty')} />
            ) : (
                <>
                    <AdminDataTable>
                        <AdminTableHead>
                            <AdminTableHeaderCell>{t('admin.admins.columns.id')}</AdminTableHeaderCell>
                            <AdminTableHeaderCell>{t('admin.admins.columns.name')}</AdminTableHeaderCell>
                            <AdminTableHeaderCell>{t('admin.admins.columns.telegram')}</AdminTableHeaderCell>
                            <AdminTableHeaderCell>{t('admin.admins.columns.phone')}</AdminTableHeaderCell>
                            <AdminTableHeaderCell className="text-end">
                                {t('admin.admins.columns.actions')}
                            </AdminTableHeaderCell>
                        </AdminTableHead>
                        <AdminTableBody>
                            {admins.map((admin) => (
                                <AdminTableRow key={admin.id}>
                                    <AdminTableCell>{admin.id}</AdminTableCell>
                                    <AdminTableCell>
                                        {admin.display_name?.trim() || `User #${admin.id}`}
                                        {member?.id === admin.id ? (
                                            <span className="ms-2 text-xs text-muted-foreground">
                                                ({t('admin.admins.you')})
                                            </span>
                                        ) : null}
                                    </AdminTableCell>
                                    <AdminTableCell>
                                        {admin.telegram_external_user_id ?? '—'}
                                        {admin.telegram_username ? (
                                            <span className="ms-1 text-muted-foreground">
                                                @{admin.telegram_username}
                                            </span>
                                        ) : null}
                                    </AdminTableCell>
                                    <AdminTableCell>{admin.phone ?? '—'}</AdminTableCell>
                                    <AdminTableCell className="text-end">
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            className="text-destructive"
                                            onClick={() => setRevokeTarget(admin)}
                                        >
                                            <Trash2 className="me-1 h-4 w-4" />
                                            {t('admin.admins.remove')}
                                        </Button>
                                    </AdminTableCell>
                                </AdminTableRow>
                            ))}
                        </AdminTableBody>
                    </AdminDataTable>

                    {meta ? <AdminPagination meta={meta} onPageChange={setPage} /> : null}
                </>
            )}

            <Dialog open={addOpen} onOpenChange={setAddOpen}>
                <DialogContent className="max-w-md">
                    <DialogHeader>
                        <DialogTitle>{t('admin.admins.addTitle')}</DialogTitle>
                        <DialogDescription>{t('admin.admins.addHint')}</DialogDescription>
                    </DialogHeader>
                    <div className="space-y-3">
                        <Input
                            value={pickerQuery}
                            onChange={(e) => setPickerQuery(e.target.value)}
                            placeholder={t('admin.admins.searchMembersPlaceholder')}
                        />
                        {pickerFetching ? (
                            <Skeleton className="h-20 w-full" />
                        ) : debouncedPickerQuery.length < 2 ? (
                            <p className="text-sm text-muted-foreground">{t('admin.admins.searchMinChars')}</p>
                        ) : candidates.length === 0 ? (
                            <p className="text-sm text-muted-foreground">{t('admin.admins.noMembers')}</p>
                        ) : (
                            <ul className="max-h-56 space-y-1 overflow-y-auto">
                                {candidates.map((candidate) => (
                                    <li key={candidate.id}>
                                        <button
                                            type="button"
                                            className={`flex w-full items-center justify-between rounded-lg px-3 py-2 text-start text-sm transition-colors ${
                                                selectedMember?.id === candidate.id
                                                    ? 'bg-brand/10 text-brand'
                                                    : 'hover:bg-muted'
                                            }`}
                                            onClick={() => setSelectedMember(candidate)}
                                        >
                                            <span>
                                                {candidate.display_name?.trim() || `User #${candidate.id}`}
                                            </span>
                                            <span className="text-xs text-muted-foreground">#{candidate.id}</span>
                                        </button>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setAddOpen(false)}>
                            {t('common.cancel')}
                        </Button>
                        <Button
                            disabled={!selectedMember || grantMutation.isPending}
                            onClick={() => {
                                if (selectedMember) {
                                    grantMutation.mutate(selectedMember.id);
                                }
                            }}
                        >
                            {grantMutation.isPending ? t('common.loading') : t('admin.admins.confirmAdd')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <Dialog open={!!revokeTarget} onOpenChange={(open) => !open && setRevokeTarget(null)}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>{t('admin.admins.removeTitle')}</DialogTitle>
                        <DialogDescription>
                            {t('admin.admins.removeConfirm', {
                                name:
                                    revokeTarget?.display_name?.trim() ||
                                    `#${revokeTarget?.id ?? ''}`,
                            })}
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setRevokeTarget(null)}>
                            {t('common.cancel')}
                        </Button>
                        <Button
                            variant="destructive"
                            disabled={!revokeTarget || revokeMutation.isPending}
                            onClick={() => {
                                if (revokeTarget) {
                                    revokeMutation.mutate(revokeTarget.id);
                                }
                            }}
                        >
                            {revokeMutation.isPending ? t('common.loading') : t('admin.admins.remove')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </div>
    );
}
