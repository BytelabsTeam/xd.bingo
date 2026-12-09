import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Plus, Trash2 } from 'lucide-react';
import { adminCitiesApi, type AdminCity } from '@/api/admin/cities';
import { adminProvincesApi } from '@/api/admin/provinces';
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

export function AdminCitiesPanel() {
    const { t } = useTranslation();
    const { toast } = useToast();
    const { locale } = useLocale();
    const queryClient = useQueryClient();

    const [page, setPage] = useState(1);
    const [countryId, setCountryId] = useState<string>('all');
    const [provinceId, setProvinceId] = useState<string>('all');
    const [search, setSearch] = useState('');
    const [aiOnly, setAiOnly] = useState(false);
    const [dialogOpen, setDialogOpen] = useState(false);
    const [editing, setEditing] = useState<AdminCity | null>(null);
    const [formName, setFormName] = useState('');
    const [formProvinceId, setFormProvinceId] = useState('');
    const [formSortOrder, setFormSortOrder] = useState('0');
    const [formLatitude, setFormLatitude] = useState('');
    const [formLongitude, setFormLongitude] = useState('');
    const [submitting, setSubmitting] = useState(false);

    const { data: countries = [] } = useQuery({
        queryKey: ['admin-location-options-countries'],
        queryFn: () => adminProvincesApi.countryOptions(),
    });

    const { data: provinceOptions = [] } = useQuery({
        queryKey: ['admin-location-options-provinces', countryId],
        queryFn: () =>
            adminProvincesApi.provinceOptions(
                countryId !== 'all' ? { country_id: Number(countryId) } : undefined,
            ),
    });

    const { data: formProvinceOptions = [] } = useQuery({
        queryKey: ['admin-location-options-provinces', 'form'],
        queryFn: () => adminProvincesApi.provinceOptions(),
        enabled: dialogOpen && editing === null,
    });

    const listParams = {
        page,
        ...(provinceId !== 'all' ? { province_id: Number(provinceId) } : {}),
        ...(countryId !== 'all' && provinceId === 'all'
            ? { country_id: Number(countryId) }
            : {}),
        ...(search ? { search } : {}),
        ...(aiOnly ? { ai_created: true } : {}),
    };

    const { data, isLoading, isError, error, refetch } = useQuery({
        queryKey: ['admin-cities', page, countryId, provinceId, search, aiOnly],
        queryFn: () => adminCitiesApi.list(listParams),
    });

    const invalidate = async () => {
        await queryClient.invalidateQueries({ queryKey: ['admin-cities'] });
        await queryClient.invalidateQueries({ queryKey: ['admin-provinces'] });
        await queryClient.invalidateQueries({ queryKey: ['admin-location-options-provinces'] });
    };

    const openCreate = () => {
        setEditing(null);
        setFormName('');
        setFormProvinceId(provinceId !== 'all' ? provinceId : '');
        setFormSortOrder('0');
        setFormLatitude('');
        setFormLongitude('');
        setDialogOpen(true);
    };

    const openEdit = (row: AdminCity) => {
        setEditing(row);
        setFormName(row.name);
        setFormProvinceId(String(row.province_id));
        setFormSortOrder(String(row.sort_order));
        setFormLatitude(row.latitude !== null ? String(row.latitude) : '');
        setFormLongitude(row.longitude !== null ? String(row.longitude) : '');
        setDialogOpen(true);
    };

    const parseOptionalNumber = (value: string): number | null => {
        const trimmed = value.trim();
        if (trimmed === '') {
            return null;
        }
        const parsed = Number(trimmed);
        return Number.isFinite(parsed) ? parsed : null;
    };

    const saveMutation = useMutation({
        mutationFn: async () => {
            const payload = {
                name: formName.trim(),
                sort_order: Number(formSortOrder) || 0,
                latitude: parseOptionalNumber(formLatitude),
                longitude: parseOptionalNumber(formLongitude),
            };
            if (editing) {
                return adminCitiesApi.update(editing.id, payload);
            }
            return adminCitiesApi.create({
                ...payload,
                province_id: Number(formProvinceId),
            });
        },
        onSuccess: async () => {
            toast({ title: t('admin.locations.cities.saved') });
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
        mutationFn: (id: number) => adminCitiesApi.destroy(id),
        onSuccess: async () => {
            toast({ title: t('admin.locations.cities.deleted') });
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
        formName.trim().length > 0 && (editing !== null || formProvinceId !== '');

    return (
        <div>
            <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                <div className="space-y-1">
                    <p className="text-sm text-muted-foreground">
                        {t('admin.locations.cities.description')}
                    </p>
                    {typeof total === 'number' && (
                        <p className="text-xs text-muted-foreground">
                            {t('admin.locations.cities.totalCount', { count: total })}
                        </p>
                    )}
                </div>
                <Button onClick={openCreate}>
                    <Plus className="h-4 w-4" />
                    {t('admin.locations.cities.create')}
                </Button>
            </div>

            <div className="mb-4 flex flex-wrap items-center gap-3">
                <Select
                    value={countryId}
                    onValueChange={(v) => {
                        setCountryId(v);
                        setProvinceId('all');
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
                <Select
                    value={provinceId}
                    onValueChange={(v) => {
                        setProvinceId(v);
                        setPage(1);
                    }}
                >
                    <SelectTrigger className="w-48">
                        <SelectValue placeholder={t('admin.locations.allProvinces')} />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">{t('admin.locations.allProvinces')}</SelectItem>
                        {provinceOptions.map((province) => (
                            <SelectItem key={province.id} value={String(province.id)}>
                                {province.name}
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
                    placeholder={t('admin.locations.cities.search')}
                />
                <div className="flex items-center gap-2">
                    <Switch
                        checked={aiOnly}
                        onCheckedChange={(checked) => {
                            setAiOnly(checked);
                            setPage(1);
                        }}
                        id="cities-ai-only"
                    />
                    <label htmlFor="cities-ai-only" className="text-sm">
                        {t('admin.locations.aiCreatedOnly')}
                    </label>
                </div>
            </div>

            {isLoading ? (
                <Skeleton className="h-64 w-full" />
            ) : isError ? (
                <AdminEmptyState
                    message={
                        resolveApiErrorMessage(error, t) || t('admin.locations.cities.loadError')
                    }
                    action={
                        <Button variant="outline" onClick={() => void refetch()}>
                            {t('common.retry')}
                        </Button>
                    }
                />
            ) : rows.length === 0 ? (
                <AdminEmptyState message={t('admin.locations.cities.empty')} />
            ) : (
                <>
                    <AdminDataTable>
                        <AdminTableHead>
                            <AdminTableHeaderCell>{t('admin.locations.id')}</AdminTableHeaderCell>
                            <AdminTableHeaderCell>{t('admin.locations.name')}</AdminTableHeaderCell>
                            <AdminTableHeaderCell>
                                {t('admin.locations.province')}
                            </AdminTableHeaderCell>
                            <AdminTableHeaderCell>
                                {t('admin.locations.country')}
                            </AdminTableHeaderCell>
                            <AdminTableHeaderCell>
                                {t('admin.locations.sortOrder')}
                            </AdminTableHeaderCell>
                            <AdminTableHeaderCell>{t('admin.locations.latLon')}</AdminTableHeaderCell>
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
                                    <AdminTableCell>{row.province?.name ?? '—'}</AdminTableCell>
                                    <AdminTableCell>{row.country?.name ?? '—'}</AdminTableCell>
                                    <AdminTableCell>{row.sort_order}</AdminTableCell>
                                    <AdminTableCell className="text-xs text-muted-foreground">
                                        {row.latitude !== null || row.longitude !== null
                                            ? `${row.latitude ?? '—'}, ${row.longitude ?? '—'}`
                                            : '—'}
                                    </AdminTableCell>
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
                                                        t('admin.locations.cities.confirmDelete', {
                                                            count: row.user_count,
                                                        }),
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
                                ? t('admin.locations.cities.editTitle')
                                : t('admin.locations.cities.createTitle')}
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
                                    {t('admin.locations.province')}
                                </label>
                                <Select value={formProvinceId} onValueChange={setFormProvinceId}>
                                    <SelectTrigger>
                                        <SelectValue
                                            placeholder={t('admin.locations.pickProvince')}
                                        />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {formProvinceOptions.map((province) => (
                                            <SelectItem
                                                key={province.id}
                                                value={String(province.id)}
                                            >
                                                {province.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                        )}
                        {editing && (
                            <p className="text-sm text-muted-foreground">
                                {t('admin.locations.cities.provinceImmutable', {
                                    province: editing.province?.name ?? '—',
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
                        <div className="grid grid-cols-2 gap-3">
                            <div className="space-y-2">
                                <label className="text-sm font-medium">
                                    {t('admin.locations.latitude')}
                                </label>
                                <Input
                                    value={formLatitude}
                                    onChange={(e) => setFormLatitude(e.target.value)}
                                    placeholder="—"
                                />
                            </div>
                            <div className="space-y-2">
                                <label className="text-sm font-medium">
                                    {t('admin.locations.longitude')}
                                </label>
                                <Input
                                    value={formLongitude}
                                    onChange={(e) => setFormLongitude(e.target.value)}
                                    placeholder="—"
                                />
                            </div>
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
