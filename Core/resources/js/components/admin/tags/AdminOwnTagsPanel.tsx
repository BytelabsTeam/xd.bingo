import { useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Download, Plus, Trash2, Upload } from 'lucide-react';
import { adminOwnTagsApi } from '@/api/admin/ownTags';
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
import { Textarea } from '@/components/ui/input';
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
import {
    downloadTextFile,
    ownTagsToCsv,
    ownTagsToJson,
    parseOwnTagsCsv,
    parseOwnTagsJson,
} from '@/lib/own-tags-import-export';
import { resolveApiErrorMessage } from '@/lib/resolve-api-error';
import type { OwnTag, TagType } from '@/types/api';

const CATEGORIES: TagType[] = [
    'Appearance',
    'Personality',
    'Habits',
    'Lifestyle',
    'Interests',
    'Values',
    'Behavior',
];

const CREATE_CATEGORIES: Exclude<TagType, 'Behavior'>[] = [
    'Appearance',
    'Personality',
    'Habits',
    'Lifestyle',
    'Interests',
    'Values',
];

type ActiveFilter = 'all' | 'active' | 'inactive';

export function AdminOwnTagsPanel() {
    const { t } = useTranslation();
    const { toast } = useToast();
    const queryClient = useQueryClient();
    const fileInputRef = useRef<HTMLInputElement>(null);

    const [page, setPage] = useState(1);
    const [category, setCategory] = useState<string>('all');
    const [activeFilter, setActiveFilter] = useState<ActiveFilter>('all');
    const [search, setSearch] = useState('');
    const [dialogOpen, setDialogOpen] = useState(false);
    const [bulkOpen, setBulkOpen] = useState(false);
    const [bulkText, setBulkText] = useState('');
    const [editing, setEditing] = useState<OwnTag | null>(null);
    const [formName, setFormName] = useState('');
    const [formCategory, setFormCategory] = useState<TagType>('Interests');
    const [formGroupSlug, setFormGroupSlug] = useState<string>('none');
    const [formSortOrder, setFormSortOrder] = useState('0');
    const [isActive, setIsActive] = useState(true);
    const [submitting, setSubmitting] = useState(false);

    const { data, isLoading, isError, error, refetch } = useQuery({
        queryKey: ['admin-own-tags', page, category, search, activeFilter],
        queryFn: () =>
            adminOwnTagsApi.list({
                page,
                ...(category !== 'all' ? { category } : {}),
                ...(search ? { search } : {}),
                ...(activeFilter === 'active'
                    ? { is_active: true }
                    : activeFilter === 'inactive'
                      ? { is_active: false }
                      : {}),
            }),
    });

    const { data: ownTagGroups = [] } = useQuery({
        queryKey: ['admin-own-tag-groups'],
        queryFn: () => adminOwnTagsApi.groups(),
    });

    const openCreate = () => {
        setEditing(null);
        setFormName('');
        setFormCategory('Interests');
        setFormGroupSlug('none');
        setFormSortOrder('0');
        setIsActive(true);
        setDialogOpen(true);
    };

    const openEdit = (row: OwnTag) => {
        setEditing(row);
        setFormName(row.name);
        setFormCategory(row.category);
        setFormGroupSlug(row.group_slug ?? 'none');
        setFormSortOrder(String(row.sort_order));
        setIsActive(row.is_active);
        setDialogOpen(true);
    };

    const saveMutation = useMutation({
        mutationFn: async () => {
            const category =
                editing?.category === 'Behavior' ? 'Behavior' : (formCategory as Exclude<TagType, 'Behavior'>);
            const body = {
                name: formName.trim(),
                category,
                group_slug:
                    category === 'Appearance' && formGroupSlug !== 'none' ? formGroupSlug : null,
                is_active: isActive,
                sort_order: Number(formSortOrder) || 0,
            };
            if (editing) {
                return adminOwnTagsApi.update(editing.id, body);
            }
            return adminOwnTagsApi.create(body);
        },
        onSuccess: async () => {
            toast({ title: t('admin.ownTags.saved') });
            setDialogOpen(false);
            await queryClient.invalidateQueries({ queryKey: ['admin-own-tags'] });
            await queryClient.invalidateQueries({ queryKey: ['admin-tags'] });
        },
        onError: (err) => {
            toast({
                title: resolveApiErrorMessage(err, t),
                variant: 'destructive',
            });
        },
    });

    const deleteMutation = useMutation({
        mutationFn: (id: number) => adminOwnTagsApi.destroy(id),
        onSuccess: async () => {
            toast({ title: t('admin.ownTags.deleted') });
            await queryClient.invalidateQueries({ queryKey: ['admin-own-tags'] });
            await queryClient.invalidateQueries({ queryKey: ['admin-tags'] });
        },
        onError: (err) => {
            toast({
                title: resolveApiErrorMessage(err, t),
                variant: 'destructive',
            });
        },
    });

    const bulkMutation = useMutation({
        mutationFn: (rows: Parameters<typeof adminOwnTagsApi.bulk>[0]) =>
            adminOwnTagsApi.bulk(rows),
        onSuccess: async (result) => {
            toast({
                title: t('admin.ownTags.bulkDone', {
                    upserted: result.upserted,
                    skipped: result.skipped,
                }),
            });
            setBulkOpen(false);
            setBulkText('');
            await queryClient.invalidateQueries({ queryKey: ['admin-own-tags'] });
            await queryClient.invalidateQueries({ queryKey: ['admin-tags'] });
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

    const parseBulkText = (text: string, filenameHint = '') => {
        const trimmed = text.trim();
        if (!trimmed) {
            throw new Error(t('admin.ownTags.bulkEmpty'));
        }
        const looksCsv =
            filenameHint.toLowerCase().endsWith('.csv') ||
            (!trimmed.startsWith('[') && !trimmed.startsWith('{') && trimmed.includes(','));
        return looksCsv ? parseOwnTagsCsv(trimmed) : parseOwnTagsJson(trimmed);
    };

    const handleBulkFile = async (file: File) => {
        try {
            const text = await file.text();
            const rows = parseBulkText(text, file.name);
            if (rows.length === 0) {
                toast({ title: t('admin.ownTags.bulkEmpty'), variant: 'destructive' });
                return;
            }
            setBulkText(JSON.stringify({ rows }, null, 2));
            toast({ title: t('admin.ownTags.bulkParsed', { count: rows.length }) });
        } catch (err) {
            toast({
                title: err instanceof Error ? err.message : t('common.error'),
                variant: 'destructive',
            });
        }
    };

    const handleBulkSubmit = async () => {
        try {
            const rows = parseBulkText(bulkText);
            if (rows.length === 0) {
                toast({ title: t('admin.ownTags.bulkEmpty'), variant: 'destructive' });
                return;
            }
            await bulkMutation.mutateAsync(rows);
        } catch (err) {
            toast({
                title: err instanceof Error ? err.message : t('common.error'),
                variant: 'destructive',
            });
        }
    };

    const handleDownload = async (format: 'json' | 'csv') => {
        try {
            const tags = await adminOwnTagsApi.export(
                category !== 'all' ? { category } : undefined,
            );
            if (format === 'csv') {
                downloadTextFile(
                    'own-tags.csv',
                    ownTagsToCsv(tags),
                    'text/csv;charset=utf-8',
                );
            } else {
                downloadTextFile(
                    'own-tags.json',
                    ownTagsToJson(tags),
                    'application/json;charset=utf-8',
                );
            }
        } catch (err) {
            toast({
                title: resolveApiErrorMessage(err, t),
                variant: 'destructive',
            });
        }
    };

    const rows = data?.data ?? [];
    const total = data?.meta?.total;

    return (
        <div>
            <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                <div className="space-y-1">
                    <p className="text-sm text-muted-foreground">{t('admin.ownTags.description')}</p>
                    {typeof total === 'number' && (
                        <p className="text-xs text-muted-foreground">
                            {t('admin.tags.totalCount', { count: total })}
                        </p>
                    )}
                </div>
                <div className="flex flex-wrap gap-2">
                    <Button variant="outline" onClick={() => void handleDownload('json')}>
                        <Download className="h-4 w-4" />
                        JSON
                    </Button>
                    <Button variant="outline" onClick={() => void handleDownload('csv')}>
                        <Download className="h-4 w-4" />
                        CSV
                    </Button>
                    <Button variant="outline" onClick={() => setBulkOpen(true)}>
                        <Upload className="h-4 w-4" />
                        {t('admin.ownTags.bulk')}
                    </Button>
                    <Button onClick={openCreate}>
                        <Plus className="h-4 w-4" />
                        {t('admin.ownTags.create')}
                    </Button>
                </div>
            </div>

            <div className="mb-4 flex flex-wrap gap-3">
                <Select
                    value={category}
                    onValueChange={(v) => {
                        setCategory(v);
                        setPage(1);
                    }}
                >
                    <SelectTrigger className="w-48">
                        <SelectValue placeholder={t('admin.ownTags.allCategories')} />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">{t('admin.ownTags.allCategories')}</SelectItem>
                        {CATEGORIES.map((c) => (
                            <SelectItem key={c} value={c}>
                                {t(`admin.member360.tags.types.${c}`)}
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
                    placeholder={t('admin.ownTags.search')}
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
                <AdminEmptyState message={t('admin.ownTags.empty')} />
            ) : (
                <>
                    <AdminDataTable>
                        <AdminTableHead>
                            <AdminTableHeaderCell>{t('admin.tags.id')}</AdminTableHeaderCell>
                            <AdminTableHeaderCell>{t('admin.ownTags.name')}</AdminTableHeaderCell>
                            <AdminTableHeaderCell>{t('admin.ownTags.category')}</AdminTableHeaderCell>
                            <AdminTableHeaderCell>{t('admin.ownTags.group')}</AdminTableHeaderCell>
                            <AdminTableHeaderCell>{t('admin.ownTags.sortOrder')}</AdminTableHeaderCell>
                            <AdminTableHeaderCell>{t('admin.ownTags.status')}</AdminTableHeaderCell>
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
                                        {t(`admin.member360.tags.types.${row.category}`)}
                                    </AdminTableCell>
                                    <AdminTableCell>
                                        {row.group_slug ?? t('admin.ownTags.groupNone')}
                                    </AdminTableCell>
                                    <AdminTableCell>{row.sort_order}</AdminTableCell>
                                    <AdminTableCell>
                                        <Badge variant={row.is_active ? 'success' : 'outline'}>
                                            {row.is_active
                                                ? t('admin.ownTags.active')
                                                : t('admin.ownTags.inactive')}
                                        </Badge>
                                    </AdminTableCell>
                                    <AdminTableCell>
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            onClick={() => {
                                                if (window.confirm(t('admin.ownTags.confirmDelete'))) {
                                                    deleteMutation.mutate(row.id);
                                                }
                                            }}
                                        >
                                            <Trash2 className="h-4 w-4" />
                                        </Button>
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
                            {editing ? t('admin.ownTags.editTitle') : t('admin.ownTags.createTitle')}
                        </DialogTitle>
                    </DialogHeader>
                    <div className="space-y-4 py-2">
                        <div className="space-y-2">
                            <label className="text-sm font-medium">{t('admin.ownTags.name')}</label>
                            <Input value={formName} onChange={(e) => setFormName(e.target.value)} />
                        </div>
                        <div className="space-y-2">
                            <label className="text-sm font-medium">{t('admin.ownTags.category')}</label>
                            {editing?.category === 'Behavior' ? (
                                <p className="text-sm text-muted-foreground">
                                    {t('admin.member360.tags.types.Behavior')}
                                </p>
                            ) : (
                                <Select
                                    value={formCategory}
                                    onValueChange={(v) => {
                                        const next = v as Exclude<TagType, 'Behavior'>;
                                        setFormCategory(next);
                                        if (next !== 'Appearance') {
                                            setFormGroupSlug('none');
                                        }
                                    }}
                                >
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {CREATE_CATEGORIES.map((c) => (
                                            <SelectItem key={c} value={c}>
                                                {t(`admin.member360.tags.types.${c}`)}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            )}
                        </div>
                        {formCategory === 'Appearance' && editing?.category !== 'Behavior' && (
                            <div className="space-y-2">
                                <label className="text-sm font-medium">{t('admin.ownTags.group')}</label>
                                <Select value={formGroupSlug} onValueChange={setFormGroupSlug}>
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="none">{t('admin.ownTags.groupNone')}</SelectItem>
                                        {ownTagGroups
                                            .filter((group) => group.category === 'Appearance')
                                            .map((group) => (
                                                <SelectItem key={group.id} value={group.slug}>
                                                    {group.name} ({group.slug})
                                                </SelectItem>
                                            ))}
                                    </SelectContent>
                                </Select>
                            </div>
                        )}
                        <div className="space-y-2">
                            <label className="text-sm font-medium">{t('admin.ownTags.sortOrder')}</label>
                            <Input
                                type="number"
                                value={formSortOrder}
                                onChange={(e) => setFormSortOrder(e.target.value)}
                            />
                        </div>
                        <div className="flex items-center justify-between">
                            <label className="text-sm font-medium">{t('admin.ownTags.active')}</label>
                            <Switch checked={isActive} onCheckedChange={setIsActive} />
                        </div>
                    </div>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setDialogOpen(false)}>
                            {t('common.cancel')}
                        </Button>
                        <Button onClick={() => void handleSubmit()} disabled={submitting || !formName.trim()}>
                            {t('common.save')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <Dialog open={bulkOpen} onOpenChange={setBulkOpen}>
                <DialogContent className="max-w-xl">
                    <DialogHeader>
                        <DialogTitle>{t('admin.ownTags.bulkTitle')}</DialogTitle>
                    </DialogHeader>
                    <div className="space-y-3 py-2">
                        <p className="text-sm text-muted-foreground">{t('admin.ownTags.bulkHint')}</p>
                        <input
                            ref={fileInputRef}
                            type="file"
                            accept=".json,.csv,application/json,text/csv"
                            className="hidden"
                            onChange={(e) => {
                                const file = e.target.files?.[0];
                                if (file) void handleBulkFile(file);
                                e.target.value = '';
                            }}
                        />
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => fileInputRef.current?.click()}
                        >
                            <Upload className="h-4 w-4" />
                            {t('admin.ownTags.bulkPickFile')}
                        </Button>
                        <Textarea
                            value={bulkText}
                            onChange={(e) => setBulkText(e.target.value)}
                            rows={12}
                            placeholder='{"rows":[{"name":"…","category":"Interests","is_active":true,"sort_order":0}]}'
                            className="font-mono text-xs"
                        />
                    </div>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setBulkOpen(false)}>
                            {t('common.cancel')}
                        </Button>
                        <Button
                            onClick={() => void handleBulkSubmit()}
                            disabled={bulkMutation.isPending || !bulkText.trim()}
                        >
                            {t('admin.ownTags.bulkSubmit')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </div>
    );
}
