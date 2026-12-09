import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { GitMerge, Plus, Trash2 } from 'lucide-react';
import { adminTagsApi, type AdminTag } from '@/api/admin/tags';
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
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Skeleton } from '@/components/ui/skeleton';
import { Switch } from '@/components/ui/switch';
import { useToast } from '@/components/ui/toast';
import { useLocale } from '@/hooks/useLocale';
import { resolveApiErrorMessage } from '@/lib/resolve-api-error';
import { formatDateTime } from '@/lib/utils';
import type { TagType } from '@/types/api';

const TAG_TYPES: TagType[] = [
    'Appearance',
    'Personality',
    'Habits',
    'Lifestyle',
    'Interests',
    'Values',
    'Behavior',
];

type ActiveFilter = 'all' | 'active' | 'inactive';

export function AdminAllTagsPanel() {
    const { t } = useTranslation();
    const { toast } = useToast();
    const { locale } = useLocale();
    const queryClient = useQueryClient();

    const [page, setPage] = useState(1);
    const [type, setType] = useState<string>('all');
    const [activeFilter, setActiveFilter] = useState<ActiveFilter>('all');
    const [search, setSearch] = useState('');
    const [dialogOpen, setDialogOpen] = useState(false);
    const [mergeOpen, setMergeOpen] = useState(false);
    const [editing, setEditing] = useState<AdminTag | null>(null);
    const [merging, setMerging] = useState<AdminTag | null>(null);
    const [formName, setFormName] = useState('');
    const [formType, setFormType] = useState<TagType>('Personality');
    const [formActive, setFormActive] = useState(true);
    const [mergeSearch, setMergeSearch] = useState('');
    const [targetTagId, setTargetTagId] = useState<string>('');
    const [submitting, setSubmitting] = useState(false);

    const listParams = {
        page,
        ...(type !== 'all' ? { type } : {}),
        ...(search ? { search } : {}),
        ...(activeFilter === 'active'
            ? { is_active: true }
            : activeFilter === 'inactive'
              ? { is_active: false }
              : {}),
    };

    const { data, isLoading, isError, error, refetch } = useQuery({
        queryKey: ['admin-tags', page, type, search, activeFilter],
        queryFn: () => adminTagsApi.list(listParams),
    });

    const { data: mergeCandidates } = useQuery({
        queryKey: ['admin-tags-merge-candidates', merging?.type, mergeSearch],
        queryFn: () =>
            adminTagsApi.list({
                page: 1,
                type: merging?.type,
                ...(mergeSearch ? { search: mergeSearch } : {}),
            }),
        enabled: mergeOpen && merging !== null,
    });

    const invalidate = async () => {
        await queryClient.invalidateQueries({ queryKey: ['admin-tags'] });
        await queryClient.invalidateQueries({ queryKey: ['admin-own-tags'] });
    };

    const openCreate = () => {
        setEditing(null);
        setFormName('');
        setFormType('Personality');
        setFormActive(true);
        setDialogOpen(true);
    };

    const openEdit = (row: AdminTag) => {
        setEditing(row);
        setFormName(row.name);
        setFormType(row.type);
        setFormActive(row.is_active);
        setDialogOpen(true);
    };

    const openMerge = (row: AdminTag) => {
        setMerging(row);
        setMergeSearch('');
        setTargetTagId('');
        setMergeOpen(true);
    };

    const saveMutation = useMutation({
        mutationFn: async () => {
            if (editing) {
                return adminTagsApi.update(editing.id, {
                    name: formName.trim(),
                    is_active: formActive,
                });
            }
            return adminTagsApi.create({ name: formName.trim(), type: formType });
        },
        onSuccess: async () => {
            toast({ title: t('admin.tags.saved') });
            setDialogOpen(false);
            await invalidate();
        },
        onError: (err) => {
            toast({
                title: resolveApiErrorMessage(err, t),
                variant: 'destructive',
            });
        },
    });

    const deleteMutation = useMutation({
        mutationFn: (id: number) => adminTagsApi.destroy(id),
        onSuccess: async () => {
            toast({ title: t('admin.tags.deleted') });
            await invalidate();
        },
        onError: (err) => {
            toast({
                title: resolveApiErrorMessage(err, t),
                variant: 'destructive',
            });
        },
    });

    const mergeMutation = useMutation({
        mutationFn: () =>
            adminTagsApi.merge(merging!.id, { target_tag_id: Number(targetTagId) }),
        onSuccess: async () => {
            toast({ title: t('admin.tags.merged') });
            setMergeOpen(false);
            setMerging(null);
            await invalidate();
        },
        onError: (err) => {
            toast({
                title: resolveApiErrorMessage(err, t),
                variant: 'destructive',
            });
        },
    });

    const handleSubmit = async () => {
        setSubmitting(true);
        try {
            await saveMutation.mutateAsync();
        } finally {
            setSubmitting(false);
        }
    };

    const rows = data?.data ?? [];
    const mergeRows = (mergeCandidates?.data ?? []).filter((row) => row.id !== merging?.id);
    const total = data?.meta?.total;

    return (
        <div>
            <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                <div className="space-y-1">
                    <p className="text-sm text-muted-foreground">{t('admin.tags.allDescription')}</p>
                    {typeof total === 'number' && (
                        <p className="text-xs text-muted-foreground">
                            {t('admin.tags.totalCount', { count: total })}
                        </p>
                    )}
                </div>
                <Button onClick={openCreate}>
                    <Plus className="h-4 w-4" />
                    {t('admin.tags.create')}
                </Button>
            </div>

            <div className="mb-4 flex flex-wrap gap-3">
                <Select
                    value={type}
                    onValueChange={(v) => {
                        setType(v);
                        setPage(1);
                    }}
                >
                    <SelectTrigger className="w-48">
                        <SelectValue placeholder={t('admin.tags.allTypes')} />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">{t('admin.tags.allTypes')}</SelectItem>
                        {TAG_TYPES.map((tagType) => (
                            <SelectItem key={tagType} value={tagType}>
                                {t(`admin.member360.tags.types.${tagType}`)}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
                <Select
                    value={activeFilter}
                    onValueChange={(v) => {
                        setActiveFilter(v as ActiveFilter);
                        setPage(1);
                    }}
                >
                    <SelectTrigger className="w-44">
                        <SelectValue placeholder={t('admin.tags.allStatuses')} />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">{t('admin.tags.allStatuses')}</SelectItem>
                        <SelectItem value="active">{t('admin.ownTags.active')}</SelectItem>
                        <SelectItem value="inactive">{t('admin.ownTags.inactive')}</SelectItem>
                    </SelectContent>
                </Select>
                <Input
                    className="max-w-xs"
                    value={search}
                    onChange={(e) => {
                        setSearch(e.target.value);
                        setPage(1);
                    }}
                    placeholder={t('admin.tags.search')}
                />
            </div>

            {isLoading ? (
                <Skeleton className="h-64 w-full" />
            ) : isError ? (
                <AdminEmptyState
                    message={resolveApiErrorMessage(error, t) || t('admin.tags.loadError')}
                    action={
                        <Button variant="outline" onClick={() => void refetch()}>
                            {t('common.retry')}
                        </Button>
                    }
                />
            ) : rows.length === 0 ? (
                <AdminEmptyState message={t('admin.tags.empty')} />
            ) : (
                <>
                    <AdminDataTable>
                        <AdminTableHead>
                            <AdminTableHeaderCell>{t('admin.tags.id')}</AdminTableHeaderCell>
                            <AdminTableHeaderCell>{t('admin.tags.name')}</AdminTableHeaderCell>
                            <AdminTableHeaderCell>{t('admin.tags.type')}</AdminTableHeaderCell>
                            <AdminTableHeaderCell>{t('admin.tags.selfCount')}</AdminTableHeaderCell>
                            <AdminTableHeaderCell>{t('admin.tags.desiredCount')}</AdminTableHeaderCell>
                            <AdminTableHeaderCell>{t('admin.tags.status')}</AdminTableHeaderCell>
                            <AdminTableHeaderCell>{t('admin.tags.createdAt')}</AdminTableHeaderCell>
                            <AdminTableHeaderCell>{'\u00a0'}</AdminTableHeaderCell>
                        </AdminTableHead>
                        <AdminTableBody>
                            {rows.map((row) => (
                                <AdminTableRow key={row.id}>
                                    <AdminTableCell className="text-muted-foreground">
                                        #{row.id}
                                    </AdminTableCell>
                                    <AdminTableCell>
                                        <button
                                            type="button"
                                            className="font-medium text-brand hover:underline"
                                            onClick={() => openEdit(row)}
                                        >
                                            {row.name}
                                        </button>
                                    </AdminTableCell>
                                    <AdminTableCell>
                                        {t(`admin.member360.tags.types.${row.type}`)}
                                    </AdminTableCell>
                                    <AdminTableCell>{row.self_count}</AdminTableCell>
                                    <AdminTableCell>{row.desired_count}</AdminTableCell>
                                    <AdminTableCell>
                                        <Badge variant={row.is_active ? 'success' : 'secondary'}>
                                            {row.is_active
                                                ? t('admin.ownTags.active')
                                                : t('admin.ownTags.inactive')}
                                        </Badge>
                                    </AdminTableCell>
                                    <AdminTableCell>
                                        {row.created_at
                                            ? formatDateTime(row.created_at, locale)
                                            : '—'}
                                    </AdminTableCell>
                                    <AdminTableCell>
                                        <div className="flex gap-1">
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                title={t('admin.tags.merge')}
                                                onClick={() => openMerge(row)}
                                            >
                                                <GitMerge className="h-4 w-4" />
                                            </Button>
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                onClick={() => {
                                                    if (window.confirm(t('admin.tags.confirmDelete'))) {
                                                        deleteMutation.mutate(row.id);
                                                    }
                                                }}
                                            >
                                                <Trash2 className="h-4 w-4" />
                                            </Button>
                                        </div>
                                    </AdminTableCell>
                                </AdminTableRow>
                            ))}
                        </AdminTableBody>
                    </AdminDataTable>
                    {data?.meta && <AdminPagination meta={data.meta} onPageChange={setPage} />}
                </>
            )}

            <Dialog open={dialogOpen} onOpenChange={setDialogOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>
                            {editing ? t('admin.tags.editTitle') : t('admin.tags.createTitle')}
                        </DialogTitle>
                    </DialogHeader>
                    <div className="space-y-4 py-2">
                        <div className="space-y-2">
                            <label className="text-sm font-medium">{t('admin.tags.name')}</label>
                            <Input value={formName} onChange={(e) => setFormName(e.target.value)} />
                        </div>
                        {!editing && (
                            <div className="space-y-2">
                                <label className="text-sm font-medium">{t('admin.tags.type')}</label>
                                <Select
                                    value={formType}
                                    onValueChange={(v) => setFormType(v as TagType)}
                                >
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {TAG_TYPES.map((tagType) => (
                                            <SelectItem key={tagType} value={tagType}>
                                                {t(`admin.member360.tags.types.${tagType}`)}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                        )}
                        {editing && (
                            <>
                                <p className="text-sm text-muted-foreground">
                                    {t('admin.tags.typeImmutable', {
                                        type: t(`admin.member360.tags.types.${editing.type}`),
                                    })}
                                </p>
                                <div className="flex items-center justify-between">
                                    <label className="text-sm font-medium">
                                        {t('admin.ownTags.active')}
                                    </label>
                                    <Switch checked={formActive} onCheckedChange={setFormActive} />
                                </div>
                            </>
                        )}
                    </div>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setDialogOpen(false)}>
                            {t('common.cancel')}
                        </Button>
                        <Button
                            onClick={() => void handleSubmit()}
                            disabled={submitting || !formName.trim()}
                        >
                            {t('common.save')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <Dialog open={mergeOpen} onOpenChange={setMergeOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>{t('admin.tags.mergeTitle')}</DialogTitle>
                    </DialogHeader>
                    <div className="space-y-4 py-2">
                        <p className="text-sm text-muted-foreground">
                            {t('admin.tags.mergeHint', { name: merging?.name ?? '' })}
                        </p>
                        <div className="space-y-2">
                            <label className="text-sm font-medium">{t('admin.tags.mergeSearch')}</label>
                            <Input
                                value={mergeSearch}
                                onChange={(e) => setMergeSearch(e.target.value)}
                                placeholder={t('admin.tags.search')}
                            />
                        </div>
                        <div className="space-y-2">
                            <label className="text-sm font-medium">{t('admin.tags.mergeTarget')}</label>
                            <Select value={targetTagId} onValueChange={setTargetTagId}>
                                <SelectTrigger>
                                    <SelectValue placeholder={t('admin.tags.mergePick')} />
                                </SelectTrigger>
                                <SelectContent>
                                    {mergeRows.map((row) => (
                                        <SelectItem key={row.id} value={String(row.id)}>
                                            #{row.id} — {row.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                    </div>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setMergeOpen(false)}>
                            {t('common.cancel')}
                        </Button>
                        <Button
                            onClick={() => mergeMutation.mutate()}
                            disabled={
                                mergeMutation.isPending || !targetTagId || merging === null
                            }
                        >
                            {t('admin.tags.merge')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </div>
    );
}
