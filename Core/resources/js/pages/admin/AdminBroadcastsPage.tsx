import { useEffect, useMemo, useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { ImagePlus, Plus, X } from 'lucide-react';
import { adminBroadcastsApi } from '@/api/admin/broadcasts';
import { AdminDateTimePicker, ADMIN_DATETIME_PICKER_ATTR } from '@/components/admin/AdminDateTimePicker';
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
import { Switch } from '@/components/ui/switch';
import { useToast } from '@/components/ui/toast';
import { useLocale } from '@/hooks/useLocale';
import { resolveApiErrorMessage } from '@/lib/resolve-api-error';
import { formatDateTime } from '@/lib/utils';
import type { AdminBroadcastSegment, BroadcastStatus } from '@/types/admin';

type ActivityMode = 'none' | 'inactive' | 'active_within';
type OnboardingFilter = 'any' | 'completed' | 'incomplete';

function buildSegment(opts: {
    activityMode: ActivityMode;
    activityDays: string;
    onboarding: OnboardingFilter;
    excludeBanned: boolean;
    excludeDeleted: boolean;
    excludeSuspended: boolean;
}): AdminBroadcastSegment {
    const days = Number(opts.activityDays);
    const segment: AdminBroadcastSegment = {
        exclude_banned: opts.excludeBanned,
        exclude_deleted: opts.excludeDeleted,
        exclude_suspended: opts.excludeSuspended,
        onboarding_completed:
            opts.onboarding === 'any' ? null : opts.onboarding === 'completed',
    };

    if (opts.activityMode === 'inactive' && Number.isFinite(days) && days > 0) {
        segment.inactive_for_days = days;
    } else if (opts.activityMode === 'active_within' && Number.isFinite(days) && days > 0) {
        segment.active_within_days = days;
    }

    return segment;
}

export function AdminBroadcastsPage() {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const { toast } = useToast();
    const queryClient = useQueryClient();
    const fileRef = useRef<HTMLInputElement>(null);

    const [page, setPage] = useState(1);
    const [dialogOpen, setDialogOpen] = useState(false);
    const [title, setTitle] = useState('');
    const [body, setBody] = useState('');
    const [scheduledAt, setScheduledAt] = useState('');
    const [activityMode, setActivityMode] = useState<ActivityMode>('none');
    const [activityDays, setActivityDays] = useState('7');
    const [onboarding, setOnboarding] = useState<OnboardingFilter>('any');
    const [excludeBanned, setExcludeBanned] = useState(true);
    const [excludeDeleted, setExcludeDeleted] = useState(true);
    const [excludeSuspended, setExcludeSuspended] = useState(true);
    const [mediaRef, setMediaRef] = useState<string | null>(null);
    const [mediaName, setMediaName] = useState<string | null>(null);
    const [uploading, setUploading] = useState(false);
    const [submitting, setSubmitting] = useState(false);
    const [previewCount, setPreviewCount] = useState<number | null>(null);
    const [previewLoading, setPreviewLoading] = useState(false);

    const { data, isLoading, refetch } = useQuery({
        queryKey: ['admin-broadcasts', page],
        queryFn: () => adminBroadcastsApi.list(page),
    });

    const segment = useMemo(
        () =>
            buildSegment({
                activityMode,
                activityDays,
                onboarding,
                excludeBanned,
                excludeDeleted,
                excludeSuspended,
            }),
        [activityMode, activityDays, onboarding, excludeBanned, excludeDeleted, excludeSuspended],
    );

    useEffect(() => {
        if (!dialogOpen) return;
        let cancelled = false;
        const timer = setTimeout(() => {
            setPreviewLoading(true);
            void adminBroadcastsApi
                .preview(segment)
                .then((res) => {
                    if (!cancelled) setPreviewCount(res.recipient_count);
                })
                .catch(() => {
                    if (!cancelled) setPreviewCount(null);
                })
                .finally(() => {
                    if (!cancelled) setPreviewLoading(false);
                });
        }, 300);
        return () => {
            cancelled = true;
            clearTimeout(timer);
        };
    }, [dialogOpen, segment]);

    const statusVariant = (s: BroadcastStatus) => {
        if (s === 'Sent') return 'success' as const;
        if (s === 'Failed') return 'destructive' as const;
        if (s === 'Sending') return 'secondary' as const;
        return 'secondary' as const;
    };

    const resetForm = () => {
        setTitle('');
        setBody('');
        setScheduledAt('');
        setActivityMode('none');
        setActivityDays('7');
        setOnboarding('any');
        setExcludeBanned(true);
        setExcludeDeleted(true);
        setExcludeSuspended(true);
        setMediaRef(null);
        setMediaName(null);
        setPreviewCount(null);
        if (fileRef.current) fileRef.current.value = '';
    };

    const handleFile = async (file: File | undefined) => {
        if (!file) return;
        setUploading(true);
        try {
            const stored = await adminBroadcastsApi.uploadMedia(file);
            setMediaRef(stored.media_ref);
            setMediaName(file.name);
        } catch (err) {
            toast({
                title: resolveApiErrorMessage(err, t),
                variant: 'destructive',
            });
            if (fileRef.current) fileRef.current.value = '';
        } finally {
            setUploading(false);
        }
    };

    const handleCreate = async () => {
        if (!body.trim()) return;
        setSubmitting(true);
        try {
            await adminBroadcastsApi.create({
                title: title.trim() || undefined,
                body: body.trim(),
                media_ref: mediaRef,
                segment,
                scheduled_at: scheduledAt
                    ? new Date(scheduledAt.includes('T') ? scheduledAt : `${scheduledAt}T00:00`).toISOString()
                    : undefined,
            });
            toast({ title: t('admin.broadcasts.created') });
            setDialogOpen(false);
            resetForm();
            void queryClient.invalidateQueries({ queryKey: ['admin-broadcasts'] });
        } catch (err) {
            toast({
                title: resolveApiErrorMessage(err, t),
                variant: 'destructive',
            });
        } finally {
            setSubmitting(false);
        }
    };

    return (
        <div>
            <AdminPageHeader
                title={t('admin.broadcasts.title')}
                description={t('admin.broadcasts.description')}
                actions={
                    <>
                        <Button variant="outline" size="sm" onClick={() => void refetch()}>
                            {t('common.refresh')}
                        </Button>
                        <Button size="sm" onClick={() => setDialogOpen(true)}>
                            <Plus className="h-4 w-4" />
                            {t('admin.broadcasts.create')}
                        </Button>
                    </>
                }
            />

            {isLoading ? (
                <Skeleton className="h-64 w-full rounded-xl" />
            ) : !data?.data.length ? (
                <AdminEmptyState message={t('admin.broadcasts.noResults')} />
            ) : (
                <>
                    <AdminDataTable>
                        <AdminTableHead>
                            <AdminTableHeaderCell>{t('admin.broadcasts.colTitle')}</AdminTableHeaderCell>
                            <AdminTableHeaderCell>{t('admin.broadcasts.colStatus')}</AdminTableHeaderCell>
                            <AdminTableHeaderCell>{t('admin.broadcasts.colRecipients')}</AdminTableHeaderCell>
                            <AdminTableHeaderCell>{t('admin.broadcasts.colScheduled')}</AdminTableHeaderCell>
                            <AdminTableHeaderCell>{t('admin.broadcasts.colSent')}</AdminTableHeaderCell>
                            <AdminTableHeaderCell>{t('admin.broadcasts.colCreated')}</AdminTableHeaderCell>
                        </AdminTableHead>
                        <AdminTableBody>
                            {data.data.map((broadcast) => (
                                <AdminTableRow key={broadcast.id}>
                                    <AdminTableCell className="max-w-xs font-medium">
                                        <p className="flex items-center gap-1.5">
                                            {broadcast.title || '—'}
                                            {broadcast.media_kind && (
                                                <Badge variant="outline" className="text-[10px]">
                                                    {broadcast.media_kind}
                                                </Badge>
                                            )}
                                        </p>
                                        <p className="mt-0.5 truncate text-xs text-muted-foreground">{broadcast.body}</p>
                                    </AdminTableCell>
                                    <AdminTableCell>
                                        <Badge variant={statusVariant(broadcast.status)}>
                                            {t(`admin.broadcastStatus.${broadcast.status}`)}
                                        </Badge>
                                    </AdminTableCell>
                                    <AdminTableCell className="text-muted-foreground">
                                        {t('admin.broadcasts.deliveryCounts', {
                                            recipients: broadcast.recipient_count,
                                            sent: broadcast.sent_count,
                                            failed: broadcast.failed_count,
                                        })}
                                    </AdminTableCell>
                                    <AdminTableCell className="text-muted-foreground">
                                        {broadcast.scheduled_at
                                            ? formatDateTime(broadcast.scheduled_at, locale)
                                            : '—'}
                                    </AdminTableCell>
                                    <AdminTableCell className="text-muted-foreground">
                                        {broadcast.sent_at ? formatDateTime(broadcast.sent_at, locale) : '—'}
                                    </AdminTableCell>
                                    <AdminTableCell className="text-muted-foreground">
                                        {formatDateTime(broadcast.created_at, locale)}
                                    </AdminTableCell>
                                </AdminTableRow>
                            ))}
                        </AdminTableBody>
                    </AdminDataTable>
                    {data.meta && <AdminPagination meta={data.meta} onPageChange={setPage} />}
                </>
            )}

            <Dialog
                open={dialogOpen}
                onOpenChange={(next) => {
                    setDialogOpen(next);
                    if (!next) resetForm();
                }}
            >
                <DialogContent
                    className="max-h-[90vh] max-w-lg overflow-y-auto"
                    onPointerDownOutside={(e) => {
                        if ((e.target as HTMLElement | null)?.closest(`[${ADMIN_DATETIME_PICKER_ATTR}]`)) {
                            e.preventDefault();
                        }
                    }}
                    onInteractOutside={(e) => {
                        if ((e.target as HTMLElement | null)?.closest(`[${ADMIN_DATETIME_PICKER_ATTR}]`)) {
                            e.preventDefault();
                        }
                    }}
                    onFocusOutside={(e) => {
                        if ((e.target as HTMLElement | null)?.closest(`[${ADMIN_DATETIME_PICKER_ATTR}]`)) {
                            e.preventDefault();
                        }
                    }}
                >
                    <DialogHeader>
                        <DialogTitle>{t('admin.broadcasts.createTitle')}</DialogTitle>
                    </DialogHeader>
                    <div className="space-y-3">
                        <Input
                            placeholder={t('admin.broadcasts.titlePlaceholder')}
                            value={title}
                            onChange={(e) => setTitle(e.target.value)}
                        />
                        <textarea
                            className="flex min-h-28 w-full rounded-xl border border-border bg-card px-3 py-2 text-sm outline-none focus:border-brand focus:ring-2 focus:ring-brand/20"
                            placeholder={t('admin.broadcasts.bodyPlaceholder')}
                            value={body}
                            onChange={(e) => setBody(e.target.value)}
                            maxLength={4096}
                        />

                        <div className="flex flex-wrap items-center gap-2">
                            <input
                                ref={fileRef}
                                type="file"
                                accept="image/jpeg,image/png,image/webp,image/gif,video/mp4,video/webm,video/quicktime"
                                className="hidden"
                                onChange={(e) => void handleFile(e.target.files?.[0])}
                            />
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                disabled={uploading || submitting}
                                onClick={() => fileRef.current?.click()}
                            >
                                <ImagePlus className="h-4 w-4" />
                                {uploading ? t('common.loading') : t('admin.broadcasts.attachMedia')}
                            </Button>
                            {mediaName && (
                                <span className="inline-flex items-center gap-1 rounded-md bg-muted px-2 py-1 text-xs">
                                    {mediaName}
                                    <button
                                        type="button"
                                        onClick={() => {
                                            setMediaRef(null);
                                            setMediaName(null);
                                            if (fileRef.current) fileRef.current.value = '';
                                        }}
                                    >
                                        <X className="h-3 w-3" />
                                    </button>
                                </span>
                            )}
                        </div>

                        <div className="space-y-2 rounded-xl border border-border p-3">
                            <p className="text-sm font-medium">{t('admin.broadcasts.filters')}</p>
                            <div className="grid gap-2 sm:grid-cols-2">
                                <div>
                                    <p className="mb-1 text-xs text-muted-foreground">
                                        {t('admin.broadcasts.activityFilter')}
                                    </p>
                                    <Select
                                        value={activityMode}
                                        onValueChange={(v) => setActivityMode(v as ActivityMode)}
                                    >
                                        <SelectTrigger dir={locale === 'fa' ? 'rtl' : 'ltr'}>
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent dir={locale === 'fa' ? 'rtl' : 'ltr'}>
                                            <SelectItem value="none">{t('admin.broadcasts.activityNone')}</SelectItem>
                                            <SelectItem value="inactive">
                                                {t('admin.broadcasts.activityInactive')}
                                            </SelectItem>
                                            <SelectItem value="active_within">
                                                {t('admin.broadcasts.activityWithin')}
                                            </SelectItem>
                                        </SelectContent>
                                    </Select>
                                </div>
                                <div>
                                    <p className="mb-1 text-xs text-muted-foreground">
                                        {t('admin.broadcasts.activityDays')}
                                    </p>
                                    <Input
                                        type="number"
                                        min={1}
                                        disabled={activityMode === 'none'}
                                        value={activityDays}
                                        onChange={(e) => setActivityDays(e.target.value)}
                                    />
                                </div>
                            </div>
                            <div>
                                <p className="mb-1 text-xs text-muted-foreground">
                                    {t('admin.broadcasts.onboardingFilter')}
                                </p>
                                <Select
                                    value={onboarding}
                                    onValueChange={(v) => setOnboarding(v as OnboardingFilter)}
                                >
                                    <SelectTrigger dir={locale === 'fa' ? 'rtl' : 'ltr'}>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent dir={locale === 'fa' ? 'rtl' : 'ltr'}>
                                        <SelectItem value="any">{t('admin.broadcasts.onboardingAny')}</SelectItem>
                                        <SelectItem value="completed">
                                            {t('admin.broadcasts.onboardingCompleted')}
                                        </SelectItem>
                                        <SelectItem value="incomplete">
                                            {t('admin.broadcasts.onboardingIncomplete')}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            <div className="space-y-2 pt-1">
                                <ToggleRow
                                    label={t('admin.broadcasts.excludeBanned')}
                                    checked={excludeBanned}
                                    onCheckedChange={setExcludeBanned}
                                />
                                <ToggleRow
                                    label={t('admin.broadcasts.excludeDeleted')}
                                    checked={excludeDeleted}
                                    onCheckedChange={setExcludeDeleted}
                                />
                                <ToggleRow
                                    label={t('admin.broadcasts.excludeSuspended')}
                                    checked={excludeSuspended}
                                    onCheckedChange={setExcludeSuspended}
                                />
                            </div>
                            <p className="text-sm text-muted-foreground">
                                {previewLoading
                                    ? t('common.loading')
                                    : previewCount === null
                                      ? t('admin.broadcasts.previewUnavailable')
                                      : t('admin.broadcasts.previewCount', { count: previewCount })}
                            </p>
                        </div>

                        <div>
                            <p className="mb-1 text-xs text-muted-foreground">
                                {t('admin.broadcasts.scheduledPlaceholder')}
                            </p>
                            <AdminDateTimePicker value={scheduledAt} onChange={setScheduledAt} />
                        </div>
                    </div>
                    <DialogFooter>
                        <Button
                            variant="outline"
                            onClick={() => setDialogOpen(false)}
                            disabled={submitting}
                        >
                            {t('common.cancel')}
                        </Button>
                        <Button
                            onClick={() => void handleCreate()}
                            disabled={submitting || uploading || !body.trim()}
                        >
                            {submitting ? t('common.loading') : t('admin.broadcasts.send')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </div>
    );
}

function ToggleRow({
    label,
    checked,
    onCheckedChange,
}: {
    label: string;
    checked: boolean;
    onCheckedChange: (v: boolean) => void;
}) {
    return (
        <label className="flex items-center justify-between gap-3 text-sm">
            <span>{label}</span>
            <Switch checked={checked} onCheckedChange={onCheckedChange} />
        </label>
    );
}
