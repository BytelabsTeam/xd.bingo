import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Link } from 'react-router-dom';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { Check, Loader2, ScanFace } from 'lucide-react';
import { adminFaceDetectionApi } from '@/api/admin/faceDetection';
import { AdminPageHeader } from '@/components/admin/AdminPageHeader';
import { AdminPagination } from '@/components/admin/AdminPagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Skeleton } from '@/components/ui/skeleton';
import { useToast } from '@/components/ui/toast';
import { resolveApiErrorMessage } from '@/lib/resolve-api-error';
import type {
    AdminFaceDetectionInvalidPhoto,
    AdminFaceDetectionScanKind,
    AdminFaceDetectionScanStatus,
} from '@/types/admin';

const OPERATION_STORAGE_KEY = 'admin_face_detection_operation_id';

function readStoredOperationId(): string | null {
    try {
        return sessionStorage.getItem(OPERATION_STORAGE_KEY);
    } catch {
        return null;
    }
}

function writeStoredOperationId(operationId: string | null): void {
    try {
        if (operationId) {
            sessionStorage.setItem(OPERATION_STORAGE_KEY, operationId);
        } else {
            sessionStorage.removeItem(OPERATION_STORAGE_KEY);
        }
    } catch {
        // ignore storage failures
    }
}

export function AdminFaceDetectionPage() {
    const { t } = useTranslation();
    const { toast } = useToast();
    const queryClient = useQueryClient();
    const [page, setPage] = useState(1);
    const [scanning, setScanning] = useState(false);
    const [operationId, setOperationId] = useState<string | null>(null);
    const [scanStatus, setScanStatus] = useState<AdminFaceDetectionScanStatus | null>(null);
    const [pollWarning, setPollWarning] = useState<string | null>(null);
    const [resultsOpen, setResultsOpen] = useState(false);
    const [invalidPhotos, setInvalidPhotos] = useState<AdminFaceDetectionInvalidPhoto[]>([]);
    const [purging, setPurging] = useState(false);
    const [confirmingId, setConfirmingId] = useState<number | null>(null);
    const [scanSummary, setScanSummary] = useState<{
        total: number;
        processed: number;
        with_face: number;
        without_face: number;
        errors: number;
    } | null>(null);
    const [scanKind, setScanKind] = useState<AdminFaceDetectionScanKind>('gallery');
    const notFoundStreakRef = useRef(0);
    const resumeCheckedRef = useRef(false);

    const query = useQuery({
        queryKey: ['admin-face-detection-members', page],
        queryFn: () => adminFaceDetectionApi.members(page, 20),
    });

    const members = query.data?.data ?? [];
    const meta = query.data?.meta;

    const progressPercent = useMemo(() => {
        if (!scanStatus) {
            return 0;
        }
        if (scanStatus.status === 'completed') {
            return 100;
        }
        if (scanStatus.total <= 0) {
            return 0;
        }
        return Math.min(100, Math.round((scanStatus.processed / scanStatus.total) * 100));
    }, [scanStatus]);

    const attachToScan = useCallback((id: string, initial?: AdminFaceDetectionScanStatus | null) => {
        writeStoredOperationId(id);
        setOperationId(id);
        setScanning(true);
        setResultsOpen(false);
        setPollWarning(null);
        setScanSummary(null);
        notFoundStreakRef.current = 0;
        if (initial) {
            setScanKind(initial.scan_kind === 'avatar' ? 'avatar' : 'gallery');
            setScanStatus(initial);
        }
    }, []);

    const finishCompleted = useCallback(
        (status: AdminFaceDetectionScanStatus) => {
            writeStoredOperationId(null);
            setPollWarning(null);
            setScanKind(status.scan_kind === 'avatar' ? 'avatar' : 'gallery');
            setScanStatus({
                ...status,
                status: 'completed',
                processed: Math.max(status.processed, status.total),
            });
            setScanSummary({
                total: status.total,
                processed: status.processed,
                with_face: status.with_face,
                without_face: status.without_face,
                errors: status.errors,
            });
            setInvalidPhotos(status.invalid_photos);
            setConfirmingId(null);

            // Keep the scanning modal at 100% briefly so the bar visibly reaches the end.
            window.setTimeout(() => {
                setScanning(false);
                setResultsOpen(true);
                void queryClient.invalidateQueries({ queryKey: ['admin-face-detection-members'] });
            }, 500);
        },
        [queryClient],
    );

    // Resume an in-progress scan after refresh / accidental modal close.
    useEffect(() => {
        if (resumeCheckedRef.current) return;
        resumeCheckedRef.current = true;

        void (async () => {
            try {
                const stored = readStoredOperationId();
                const active = await adminFaceDetectionApi.activeScan();
                if (active.active && active.scan) {
                    const status = active.scan.status;
                    if (status === 'queued' || status === 'running') {
                        attachToScan(active.scan.operation_id, active.scan);
                        return;
                    }
                }

                if (stored) {
                    const status = await adminFaceDetectionApi.scanStatus(stored);
                    if (status.status === 'queued' || status.status === 'running') {
                        attachToScan(stored, status);
                        return;
                    }
                    // Stale completed id — do not reopen old results automatically.
                    writeStoredOperationId(null);
                }
            } catch {
                // Stay idle; user can press scan again.
            }
        })();
    }, [attachToScan, finishCompleted]);

    useEffect(() => {
        if (!operationId || !scanning) {
            return;
        }

        let cancelled = false;
        let timer: ReturnType<typeof setTimeout> | undefined;

        const poll = async () => {
            try {
                const status = await adminFaceDetectionApi.scanStatus(operationId);
                if (cancelled) return;

                if (status.status === 'not_found') {
                    notFoundStreakRef.current += 1;
                    setPollWarning(t('admin.faceDetection.pollRetrying'));
                    // Cache blips happen; only fail after many consecutive misses.
                    if (notFoundStreakRef.current >= 10) {
                        setScanning(false);
                        writeStoredOperationId(null);
                        toast({
                            title: t('admin.faceDetection.scanFailed'),
                            description: t('admin.faceDetection.scanFailedHint'),
                            variant: 'destructive',
                        });
                        return;
                    }
                    timer = setTimeout(() => {
                        void poll();
                    }, 2000);
                    return;
                }

                notFoundStreakRef.current = 0;
                setPollWarning(null);
                setScanStatus(status);

                if (status.status === 'completed') {
                    finishCompleted(status);
                    return;
                }

                if (status.status === 'failed') {
                    setScanning(false);
                    writeStoredOperationId(null);
                    toast({
                        title: t('admin.faceDetection.scanFailed'),
                        description: status.error_message ?? t('admin.faceDetection.scanFailedHint'),
                        variant: 'destructive',
                    });
                    return;
                }

                timer = setTimeout(() => {
                    void poll();
                }, 1500);
            } catch {
                if (cancelled) return;
                // Never close the modal on transient network/API errors — keep polling.
                setPollWarning(t('admin.faceDetection.pollRetrying'));
                timer = setTimeout(() => {
                    void poll();
                }, 2500);
            }
        };

        void poll();

        return () => {
            cancelled = true;
            if (timer) clearTimeout(timer);
        };
    }, [operationId, scanning, finishCompleted, t, toast]);

    const handleStartScan = useCallback(
        async (kind: AdminFaceDetectionScanKind = 'gallery') => {
            setResultsOpen(false);
            setPollWarning(null);
            setInvalidPhotos([]);
            setScanSummary(null);
            setScanKind(kind);
            writeStoredOperationId(null);

            try {
                // Only resume an in-flight scan. Never replay a completed result cache.
                const active = await adminFaceDetectionApi.activeScan();
                if (active.active && active.scan) {
                    const st = active.scan.status;
                    if (st === 'queued' || st === 'running') {
                        setScanKind(active.scan.scan_kind === 'avatar' ? 'avatar' : 'gallery');
                        attachToScan(active.scan.operation_id, active.scan);
                        toast({ title: t('admin.faceDetection.scanResumed') });
                        return;
                    }
                }

                setScanning(true);
                const start =
                    kind === 'avatar'
                        ? await adminFaceDetectionApi.startAvatarScan()
                        : await adminFaceDetectionApi.startScan();
                const { operation_id, resumed } = start;
                const status = await adminFaceDetectionApi.scanStatus(operation_id);
                setScanKind(status.scan_kind === 'avatar' ? 'avatar' : kind);
                attachToScan(operation_id, status);

                if (status.status === 'completed') {
                    finishCompleted(status);
                    return;
                }

                if (resumed) {
                    toast({ title: t('admin.faceDetection.scanResumed') });
                }
            } catch (error) {
                try {
                    const active = await adminFaceDetectionApi.activeScan();
                    if (
                        active.active &&
                        active.scan &&
                        (active.scan.status === 'queued' || active.scan.status === 'running')
                    ) {
                        setScanKind(active.scan.scan_kind === 'avatar' ? 'avatar' : 'gallery');
                        attachToScan(active.scan.operation_id, active.scan);
                        toast({ title: t('admin.faceDetection.scanResumed') });
                        return;
                    }
                } catch {
                    // fall through
                }

                setScanning(false);
                toast({
                    title: t('admin.faceDetection.scanFailed'),
                    description: resolveApiErrorMessage(error),
                    variant: 'destructive',
                });
            }
        },
        [attachToScan, finishCompleted, t, toast],
    );

    const handleConfirmFace = async (photoId: number) => {
        setConfirmingId(photoId);
        try {
            if (scanKind === 'avatar') {
                await adminFaceDetectionApi.confirmAvatarFaces([photoId]);
            } else {
                await adminFaceDetectionApi.confirmFaces([photoId]);
            }
            setInvalidPhotos((prev) => prev.filter((photo) => photo.id !== photoId));
            setScanSummary((prev) =>
                prev
                    ? {
                          ...prev,
                          with_face: prev.with_face + 1,
                          without_face: Math.max(0, prev.without_face - 1),
                      }
                    : prev,
            );
            toast({ title: t('admin.faceDetection.confirmFaceSuccess') });
            void queryClient.invalidateQueries({ queryKey: ['admin-face-detection-members'] });
        } catch (error) {
            toast({
                title: t('admin.faceDetection.confirmFaceFailed'),
                description: resolveApiErrorMessage(error),
                variant: 'destructive',
            });
        } finally {
            setConfirmingId(null);
        }
    };

    const handlePurge = async () => {
        if (invalidPhotos.length === 0) {
            setResultsOpen(false);
            return;
        }

        setPurging(true);
        try {
            const result =
                scanKind === 'avatar'
                    ? await adminFaceDetectionApi.purgeAvatars(invalidPhotos.map((p) => p.user_id))
                    : await adminFaceDetectionApi.purge(invalidPhotos.map((p) => p.id));
            toast({
                title:
                    scanKind === 'avatar'
                        ? t('admin.faceDetection.purgeAvatarsSuccess', { count: result.deleted })
                        : t('admin.faceDetection.purgeSuccess', { count: result.deleted }),
            });
            setResultsOpen(false);
            setInvalidPhotos([]);
            void queryClient.invalidateQueries({ queryKey: ['admin-face-detection-members'] });
        } catch (error) {
            toast({
                title: t('admin.faceDetection.purgeFailed'),
                description: resolveApiErrorMessage(error),
                variant: 'destructive',
            });
        } finally {
            setPurging(false);
        }
    };

    return (
        <div className="space-y-6">
            <AdminPageHeader
                title={t('admin.faceDetection.title')}
                description={t('admin.faceDetection.description')}
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        <Button onClick={() => void handleStartScan('gallery')} disabled={scanning}>
                            {scanning && scanKind === 'gallery' ? (
                                <Loader2 className="me-2 h-4 w-4 animate-spin" />
                            ) : (
                                <ScanFace className="me-2 h-4 w-4" />
                            )}
                            {scanning && scanKind === 'gallery'
                                ? t('admin.faceDetection.scanningButton')
                                : t('admin.faceDetection.scanAll')}
                        </Button>
                        <Button
                            variant="outline"
                            onClick={() => void handleStartScan('avatar')}
                            disabled={scanning}
                        >
                            {scanning && scanKind === 'avatar' ? (
                                <Loader2 className="me-2 h-4 w-4 animate-spin" />
                            ) : (
                                <ScanFace className="me-2 h-4 w-4" />
                            )}
                            {scanning && scanKind === 'avatar'
                                ? t('admin.faceDetection.scanningButton')
                                : t('admin.faceDetection.scanAvatars')}
                        </Button>
                    </div>
                }
            />

            {query.isLoading ? (
                <div className="space-y-4">
                    {Array.from({ length: 4 }).map((_, i) => (
                        <Skeleton key={i} className="h-36 w-full rounded-xl" />
                    ))}
                </div>
            ) : members.length === 0 ? (
                <p className="text-sm text-muted-foreground">{t('admin.faceDetection.empty')}</p>
            ) : (
                <div className="space-y-4">
                    {members.map((member) => (
                        <div
                            key={member.id}
                            className="rounded-xl border border-border bg-card p-4 shadow-sm"
                        >
                            <div className="mb-3 flex flex-wrap items-center gap-2">
                                <Link
                                    to={`/admin/members/${member.id}`}
                                    className="text-base font-medium text-foreground hover:underline"
                                >
                                    {member.display_name ?? t('admin.faceDetection.unnamed')}
                                </Link>
                                <span className="text-sm text-muted-foreground">#{member.id}</span>
                                <Badge variant={member.has_face_in_profile ? 'success' : 'destructive'}>
                                    {member.has_face_in_profile
                                        ? t('admin.faceDetection.hasFace')
                                        : t('admin.faceDetection.noFace')}
                                </Badge>
                                <span className="text-xs text-muted-foreground">
                                    {t('admin.faceDetection.photoCount', { count: member.photos.length })}
                                </span>
                            </div>
                            <div className="grid grid-cols-3 gap-2 sm:grid-cols-4 md:grid-cols-6">
                                {member.photos.map((photo) => (
                                    <div
                                        key={photo.id}
                                        className={`relative aspect-square overflow-hidden rounded-lg border ${
                                            photo.face_detected === false
                                                ? 'border-destructive'
                                                : 'border-border'
                                        }`}
                                    >
                                        <img
                                            src={photo.url}
                                            alt=""
                                            className="h-full w-full object-cover"
                                        />
                                        {photo.is_primary && (
                                            <span className="absolute start-1 top-1 rounded bg-black/60 px-1.5 py-0.5 text-[10px] text-white">
                                                {t('admin.faceDetection.primary')}
                                            </span>
                                        )}
                                        {photo.face_detected === false && (
                                            <span className="absolute inset-x-0 bottom-0 bg-destructive/80 px-1 py-0.5 text-center text-[10px] text-white">
                                                {t('admin.faceDetection.noFaceBadge')}
                                            </span>
                                        )}
                                        {photo.face_detected === null && (
                                            <span className="absolute inset-x-0 bottom-0 bg-black/50 px-1 py-0.5 text-center text-[10px] text-white">
                                                {t('admin.faceDetection.unanalyzed')}
                                            </span>
                                        )}
                                    </div>
                                ))}
                            </div>
                        </div>
                    ))}
                </div>
            )}

            {meta && <AdminPagination meta={meta} onPageChange={setPage} />}

            <Dialog open={scanning} onOpenChange={() => undefined}>
                <DialogContent
                    className="sm:max-w-md"
                    onPointerDownOutside={(e) => e.preventDefault()}
                    onEscapeKeyDown={(e) => e.preventDefault()}
                >
                    <DialogHeader>
                        <DialogTitle>
                            {scanKind === 'avatar'
                                ? t('admin.faceDetection.scanningAvatarsTitle')
                                : t('admin.faceDetection.scanningTitle')}
                        </DialogTitle>
                        <DialogDescription>
                            {scanKind === 'avatar'
                                ? t('admin.faceDetection.scanningAvatarsDescription')
                                : t('admin.faceDetection.scanningDescription')}
                        </DialogDescription>
                    </DialogHeader>
                    <div className="space-y-3 py-2">
                        <div className="flex items-center justify-between text-sm">
                            <span className="text-muted-foreground">
                                {t('admin.faceDetection.progressLabel', {
                                    processed: scanStatus?.processed ?? 0,
                                    total: scanStatus?.total ?? 0,
                                })}
                            </span>
                            <span className="tabular-nums font-medium">{progressPercent}%</span>
                        </div>
                        <div
                            className="relative h-3 w-full overflow-hidden rounded-full bg-muted"
                            role="progressbar"
                            aria-valuemin={0}
                            aria-valuemax={100}
                            aria-valuenow={progressPercent}
                        >
                            <div
                                className="h-full rounded-full bg-primary transition-[width] duration-500 ease-out"
                                style={{ width: `${progressPercent}%` }}
                            />
                        </div>
                        <div className="grid grid-cols-3 gap-2 text-center text-xs text-muted-foreground">
                            <div>
                                <div className="tabular-nums text-base font-medium text-foreground">
                                    {scanStatus?.with_face ?? 0}
                                </div>
                                {t('admin.faceDetection.statWithFace')}
                            </div>
                            <div>
                                <div className="tabular-nums text-base font-medium text-foreground">
                                    {scanStatus?.without_face ?? 0}
                                </div>
                                {t('admin.faceDetection.statWithoutFace')}
                            </div>
                            <div>
                                <div className="tabular-nums text-base font-medium text-foreground">
                                    {scanStatus?.errors ?? 0}
                                </div>
                                {t('admin.faceDetection.statErrors')}
                            </div>
                        </div>
                        {pollWarning ? (
                            <p className="text-center text-xs text-amber-600 dark:text-amber-400">
                                {pollWarning}
                            </p>
                        ) : null}
                        <div className="flex justify-center pt-2">
                            <Loader2 className="h-6 w-6 animate-spin text-primary" />
                        </div>
                    </div>
                </DialogContent>
            </Dialog>

            <Dialog open={resultsOpen} onOpenChange={setResultsOpen}>
                <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-3xl">
                    <DialogHeader>
                        <DialogTitle>
                            {scanKind === 'avatar'
                                ? t('admin.faceDetection.avatarResultsTitle')
                                : t('admin.faceDetection.resultsTitle')}
                        </DialogTitle>
                        <DialogDescription>
                            {invalidPhotos.length === 0
                                ? t('admin.faceDetection.resultsEmpty')
                                : scanKind === 'avatar'
                                  ? t('admin.faceDetection.avatarResultsDescription', {
                                        count: invalidPhotos.length,
                                    })
                                  : t('admin.faceDetection.resultsDescription', {
                                        count: invalidPhotos.length,
                                    })}
                        </DialogDescription>
                    </DialogHeader>

                    {scanSummary ? (
                        <div className="grid grid-cols-2 gap-3 rounded-xl border border-border bg-muted/40 p-3 sm:grid-cols-4">
                            <div className="text-center">
                                <div className="tabular-nums text-lg font-semibold text-foreground">
                                    {scanSummary.processed}
                                </div>
                                <div className="text-xs text-muted-foreground">
                                    {t('admin.faceDetection.statProcessed')}
                                </div>
                            </div>
                            <div className="text-center">
                                <div className="tabular-nums text-lg font-semibold text-foreground">
                                    {scanSummary.with_face}
                                </div>
                                <div className="text-xs text-muted-foreground">
                                    {t('admin.faceDetection.statWithFace')}
                                </div>
                            </div>
                            <div className="text-center">
                                <div className="tabular-nums text-lg font-semibold text-destructive">
                                    {scanSummary.without_face}
                                </div>
                                <div className="text-xs text-muted-foreground">
                                    {t('admin.faceDetection.statWithoutFace')}
                                </div>
                            </div>
                            <div className="text-center">
                                <div className="tabular-nums text-lg font-semibold text-foreground">
                                    {scanSummary.errors}
                                </div>
                                <div className="text-xs text-muted-foreground">
                                    {t('admin.faceDetection.statErrors')}
                                </div>
                            </div>
                        </div>
                    ) : null}

                    {invalidPhotos.length > 0 ? (
                        <div className="grid grid-cols-3 gap-3 py-2">
                            {invalidPhotos.map((photo) => (
                                <div
                                    key={photo.id}
                                    className="relative overflow-hidden rounded-lg border border-border"
                                >
                                    <div className="aspect-square">
                                        <img
                                            src={photo.url}
                                            alt=""
                                            className="h-full w-full object-cover"
                                        />
                                    </div>
                                    <div className="space-y-1 p-2">
                                        <p className="truncate text-xs font-medium">
                                            {photo.display_name ??
                                                t('admin.faceDetection.unnamed')}
                                        </p>
                                        <p className="text-[10px] text-muted-foreground">
                                            #{photo.user_id}
                                            {photo.is_primary
                                                ? ` · ${t('admin.faceDetection.primary')}`
                                                : ''}
                                        </p>
                                    </div>
                                    <button
                                        type="button"
                                        className="absolute end-1 top-1 flex h-8 w-8 items-center justify-center rounded-full bg-emerald-600 text-white shadow-sm hover:bg-emerald-500 disabled:opacity-50"
                                        aria-label={t('admin.faceDetection.confirmFace')}
                                        disabled={confirmingId === photo.id || purging}
                                        title={t('admin.faceDetection.confirmFaceHint')}
                                        onClick={() => void handleConfirmFace(photo.id)}
                                    >
                                        {confirmingId === photo.id ? (
                                            <Loader2 className="h-4 w-4 animate-spin" />
                                        ) : (
                                            <Check className="h-4 w-4" strokeWidth={3} />
                                        )}
                                    </button>
                                </div>
                            ))}
                        </div>
                    ) : null}

                    <DialogFooter>
                        <Button variant="outline" onClick={() => setResultsOpen(false)} disabled={purging}>
                            {t('admin.faceDetection.cancel')}
                        </Button>
                        <Button
                            variant="destructive"
                            disabled={purging || invalidPhotos.length === 0}
                            onClick={() => void handlePurge()}
                        >
                            {purging && <Loader2 className="me-2 h-4 w-4 animate-spin" />}
                            {t('admin.faceDetection.confirmDelete', { count: invalidPhotos.length })}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </div>
    );
}
