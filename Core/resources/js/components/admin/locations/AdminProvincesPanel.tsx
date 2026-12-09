import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Plus, Trash2 } from 'lucide-react';
import { adminProvincesApi, type AdminProvince } from '@/api/admin/provinces';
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

export function AdminProvincesPanel() {
    const { t } = useTranslation();
    const { toast } = useToast();
    const { locale } = useLocale();
    const queryClient = useQueryClient();

    const [page, setPage] = useState(1);
    const [countryId, setCountryId] = useState<string>('all');
    const [search, setSearch] = useState('');
    const [aiOnly, setAiOnly] = useState(false);
    const [dialogOpen, setDialogOpen] = useState(false);
    const [editing, setEditing] = useState<AdminProvince | null>(null);
    const [formName, setFormName] = useState('');
    const [formCountryId, setFormCountryId] = useState('');
    const [formSortOrder, setFormSortOrder] = useState('0');
    const [submitting, setSubmitting] = useState(false);

    const { data: countries = [] } = useQuery({
        queryKey: ['admin-location-options-countries'],
        queryFn: () => adminProvincesApi.countryOptions(),
    });

    const listParams = {
        page,
        ...(countryId !== 'all' ? { country_id: Number(countryId) } : {}),
        ...(search ? { search } : {}),
        ...(aiOnly ? { ai_created: true } : {}),
    };

    const { data, isLoading, isError, error, refetch } = useQuery({
        queryKey: ['admin-provinces', page, countryId, search, aiOnly],
        queryFn: () => adminProvincesApi.list(listParams),
    });

    const invalidate = async () => {
        await queryClient.invalidateQueries({ queryKey: ['admin-provinces'] });
        await queryClient.invalidateQueries({ queryKey: ['admin-cities'] });
        await queryClient.invalidateQueries({ queryKey: ['admin-location-options-provinces'] });
    };

    const openCreate = () => {
        setEditing(null);
        setFormName('');
        setFormCountryId(countryId !== 'all' ? countryId : '');
        setFormSortOrder('0');
        setDialogOpen(true);
    };

    const openEdit = (row: AdminProvince) => {
        setEditing(row);
        setFormName(row.name);
        setFormCountryId(row.country_id !== null ? String(row.country_id) : '');
        setFormSortOrder(String(row.sort_order));
        setDialogOpen(true);
    };

    const saveMutation = useMutation({
        mutationFn: async () => {
            const payload = {
                name: formName.trim(),
                sort_order: Number(formSortOrder) || 0,
            };
            if (editing) {
                return adminProvincesApi.update(editing.id, payload);
            }
            return adminProvincesApi.create({
                ...payload,
                country_id: Number(formCountryId),
            });
        },
        onSuccess: async () => {
            toast({ title: t('admin.locations.provinces.saved') });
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
        mutationFn: (id: number) => adminProvincesApi.destroy(id),
        onSuccess: async () => {
            toast({ title: t('admin.locations.provinces.deleted') });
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
    const total = data?.meta?.total;
    const canSubmit =
        formName.trim().length > 0 && (editing !== null || formCountryId !== '');

    return (
        <div>
            <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                <div className="space-y-1">
                    <p className="text-sm text-muted-foreground">
                        {t('admin.locations.provinces.description')}
                    </p>
                    {typeof total === 'number' && (
                        <p className="text-xs text-muted-foreground">
                            {t('admin.locations.provinces.totalCount', { count: total })}
                        </p>
                    )}
                </div>
                <Button onClick={openCreate}>
                    <Plus className="h-4 w-4" />
                    {t('admin.locations.provinces.create')}
                </Button>
            </div>

            <div className="mb-4 flex flex-wrap items-center gap-3">
                <Select
                    value={countryId}
                    onValueChange={(v) => {
                        setCountryId(v);
                        setPage(1);
                    }}
                >
                    <SelectTrigger className="w-48">
                        <SelectValue placeholder={t('admin.locations.allCountries')} />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">{t('admin.locations.allCountries')}</SelectItem>
                        {countries.map((country) => (
                            <SelectItem key={country.id} value={String(country.id)}>
                                {country.name}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
                <Input
                    className="max-w-xs"
                    value={search}
                    onChange={(e) => {
                        setSearch(e.target.value);
                        setPage(1);
                    }}
                    placeholder={t('admin.locations.provinces.search')}
                />
                <div className="flex items-center gap-2">
                    <Switch
                        checked={aiOnly}
                        onCheckedChange={(checked) => {
                            setAiOnly(checked);
                            setPage(1);
                        }}
                        id="provinces-ai-only"
                    />
                    <label htmlFor="provinces-ai-only" className="text-sm">
                        {t('admin.locations.aiCreatedOnly')}
                    </label>
                </div>
            </div>

            {isLoading ? (
                <Skeleton className="h-64 w-full" />
            ) : isError ? (
                <AdminEmptyState
                    message={
                        resolveApiErrorMessage(error, t) ||
                        t('admin.locations.provinces.loadError')
                    }
                    action={
                        <Button variant="outline" onClick={() => void refetch()}>
                            {t('common.retry')}
                        </Button>
                    }
                />
            ) : rows.length === 0 ? (
                <AdminEmptyState message={t('admin.locations.provinces.empty')} />
            ) : (
                <>
                    <AdminDataTable>
                        <AdminTableHead>
                            <AdminTableHeaderCell>{t('admin.locations.id')}</AdminTableHeaderCell>
                            <AdminTableHeaderCell>{t('admin.locations.name')}</AdminTableHeaderCell>
                            <AdminTableHeaderCell>
                                {t('admin.locations.country')}
                            </AdminTableHeaderCell>
                            <AdminTableHeaderCell>
                                {t('admin.locations.sortOrder')}
                            </AdminTableHeaderCell>
                            <AdminTableHeaderCell>
                                {t('admin.locations.cityCount')}
                            </AdminTableHeaderCell>
                            <AdminTableHeaderCell>
                                {t('admin.locations.userCount')}
                            </AdminTableHeaderCell>
                            <AdminTableHeaderCell>
                                {t('admin.locations.createdAt')}
                            </AdminTableHeaderCell>
                            <AdminTableHeaderCell>{'\u00a0'}</AdminTableHeaderCell>
                        </AdminTableHead>
                        <AdminTableBody>
                            {rows.map((row) => (
                                <AdminTableRow key={row.id}>
                                    <AdminTableCell className="text-muted-foreground">
                                        #{row.id}
                                    </AdminTableCell>
                                    <AdminTableCell>
                                        <div className="flex flex-wrap items-center gap-2">
                                            <button
                                                type="button"
                                                className="font-medium text-brand hover:underline"
                                                onClick={() => openEdit(row)}
                                            >
                                                {row.name}
                                            </button>
                                            {row.is_ai_created && (
                                                <Badge variant="secondary">
                                                    {t('admin.locations.aiCreated')}
                                                </Badge>
                                            )}
                                        </div>
                                    </AdminTableCell>
                                    <AdminTableCell>{row.country?.name ?? '—'}</AdminTableCell>
                                    <AdminTableCell>{row.sort_order}</AdminTableCell>
                                    <AdminTableCell>{row.city_count}</AdminTableCell>
                                    <AdminTableCell>{row.user_count}</AdminTableCell>
                                    <AdminTableCell>
                                        {row.created_at
                                            ? formatDateTime(row.created_at, locale)
                                            : '—'}
                                    </AdminTableCell>
                                    <AdminTableCell>
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            onClick={() => {
                                                if (
                                                    window.confirm(
                                                        t(
                                                            'admin.locations.provinces.confirmDelete',
                                                            {
                                                                cities: row.city_count,
                                                                users: row.user_count,
                                                            },
                                                        ),
                                                    )
                                                ) {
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
                            {editing
                                ? t('admin.locations.provinces.editTitle')
                                : t('admin.locations.provinces.createTitle')}
                        </DialogTitle>
                    </DialogHeader>
                    <div className="space-y-4 py-2">
                        <div className="space-y-2">
                            <label className="text-sm font-medium">{t('admin.locations.name')}</label>
                            <Input value={formName} onChange={(e) => setFormName(e.target.value)} />
                        </div>
                        {!editing && (
                            <div className="space-y-2">
                                <label className="text-sm font-medium">
                                    {t('admin.locations.country')}
                                </label>
                                <Select value={formCountryId} onValueChange={setFormCountryId}>
                                    <SelectTrigger>
                                        <SelectValue
                                            placeholder={t('admin.locations.pickCountry')}
                                        />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {countries.map((country) => (
                                            <SelectItem
                                                key={country.id}
                                                value={String(country.id)}
                                            >
                                                {country.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                        )}
                        {editing && (
                            <p className="text-sm text-muted-foreground">
                                {t('admin.locations.provinces.countryImmutable', {
                                    country: editing.country?.name ?? '—',
                                })}
                            </p>
                        )}
                        <div className="space-y-2">
                            <label className="text-sm font-medium">
                                {t('admin.locations.sortOrder')}
                            </label>
                            <Input
                                type="number"
                                min={0}
                                value={formSortOrder}
                                onChange={(e) => setFormSortOrder(e.target.value)}
                            />
                        </div>
                    </div>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setDialogOpen(false)}>
                            {t('common.cancel')}
                        </Button>
                        <Button
                            onClick={() => void handleSubmit()}
                            disabled={submitting || !canSubmit}
                        >
                            {t('common.save')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </div>
    );
}
