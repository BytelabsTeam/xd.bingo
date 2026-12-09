import { X } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { chatApi } from '@/api/chat';
import { Skeleton } from '@/components/ui/skeleton';
import {
    ChatMediaDownloadError,
    downloadChatMediaImage,
    type ChatMediaDownloadProgress,
} from '@/lib/chat-media-download';
import { preloadChatImageThumbnail } from '@/lib/chat-media-preload';
import { cn } from '@/lib/utils';

interface ChatProgressiveImageProps {
    sessionId?: number | null;
    thumbnailUrl?: string | null;
    mediaUrl?: string | null;
    mediaRef?: string | null;
    eagerLoad?: boolean;
    onClick?: () => void;
    onUrlsResolved?: (urls: { media_url: string | null; thumbnail_url: string | null }) => void;
}

type DownloadPhase = 'idle' | 'downloading' | 'complete' | 'cancelled' | 'error';

function isBlobUrl(url: string | null | undefined): boolean {
    return Boolean(url?.startsWith('blob:'));
}

function ChatMediaDownloadRing({
    percent,
    onCancel,
    ariaLabel,
}: {
    percent: number | null;
    onCancel: () => void;
    ariaLabel: string;
}) {
    const radius = 18;
    const circumference = 2 * Math.PI * radius;
    const progress = percent ?? 0;
    const dashOffset = circumference - (progress / 100) * circumference;

    return (
        <div className="pointer-events-auto absolute inset-0 z-20 flex items-center justify-center bg-black/20">
            <button
                type="button"
                onClick={(event) => {
                    event.stopPropagation();
                    onCancel();
                }}
                aria-label={ariaLabel}
                className="relative flex h-11 w-11 items-center justify-center rounded-full bg-black/55 text-white backdrop-blur-sm transition-transform active:scale-95"
            >
                <svg
                    className="absolute inset-0 h-full w-full -rotate-90"
                    viewBox="0 0 44 44"
                    aria-hidden
                >
                    <circle
                        cx="22"
                        cy="22"
                        r={radius}
                        fill="none"
                        stroke="currentColor"
                        strokeOpacity="0.2"
                        strokeWidth="3"
                    />
                    <circle
                        cx="22"
                        cy="22"
                        r={radius}
                        fill="none"
                        stroke="currentColor"
                        strokeWidth="3"
                        strokeLinecap="round"
                        strokeDasharray={circumference}
                        strokeDashoffset={percent === null ? circumference * 0.25 : dashOffset}
                        className={percent === null ? 'animate-pulse' : 'transition-[stroke-dashoffset] duration-150'}
                    />
                </svg>
                <X className="relative h-4 w-4" />
            </button>
        </div>
    );
}

export function ChatProgressiveImage({
    sessionId,
    thumbnailUrl,
    mediaUrl,
    mediaRef,
    eagerLoad = false,
    onClick,
    onUrlsResolved,
}: ChatProgressiveImageProps) {
    const { t } = useTranslation();
    const [thumbReady, setThumbReady] = useState(false);
    const [aspectRatio, setAspectRatio] = useState<number | null>(null);
    const [phase, setPhase] = useState<DownloadPhase>('idle');
    const [progress, setProgress] = useState<ChatMediaDownloadProgress | null>(null);
    const [fullBlobUrl, setFullBlobUrl] = useState<string | null>(null);
    const [resolvedMediaUrl, setResolvedMediaUrl] = useState<string | null>(mediaUrl ?? null);
    const [resolvedThumbUrl, setResolvedThumbUrl] = useState<string | null>(thumbnailUrl ?? null);

    const abortRef = useRef<AbortController | null>(null);
    const blobUrlRef = useRef<string | null>(null);
    const downloadTokenRef = useRef(0);

    const thumbSrc = resolvedThumbUrl;
    const fullSrc = resolvedMediaUrl;
    const instantBlob = isBlobUrl(fullSrc);
    const hasSeparateFull = Boolean(fullSrc && thumbSrc && fullSrc !== thumbSrc && !instantBlob);
    const waitingForUrls = Boolean(mediaRef) && !thumbSrc && !fullSrc;

    useEffect(() => {
        setResolvedMediaUrl(mediaUrl ?? null);
    }, [mediaUrl]);

    useEffect(() => {
        setResolvedThumbUrl(thumbnailUrl ?? null);
    }, [thumbnailUrl]);

    useEffect(() => {
        setThumbReady(false);
        setAspectRatio(null);
        setPhase('idle');
        setProgress(null);
        setFullBlobUrl(null);
        if (blobUrlRef.current) {
            URL.revokeObjectURL(blobUrlRef.current);
            blobUrlRef.current = null;
        }
    }, [mediaRef]);

    useEffect(() => {
        return () => {
            abortRef.current?.abort();
            if (blobUrlRef.current) {
                URL.revokeObjectURL(blobUrlRef.current);
                blobUrlRef.current = null;
            }
        };
    }, []);

    useEffect(() => {
        if (thumbSrc) {
            preloadChatImageThumbnail(thumbSrc);
        }
    }, [thumbSrc]);

    const refreshUrls = useCallback(
        async (updateState = true): Promise<string | null> => {
        if (!sessionId || !mediaRef) {
            return null;
        }

        try {
            const response = await chatApi.resolveMediaUrls(sessionId, [mediaRef]);
            const entry = response.urls[mediaRef];
            if (!entry) {
                return null;
            }

            if (updateState) {
                if (entry.thumbnail_url) {
                    setResolvedThumbUrl(entry.thumbnail_url);
                }
                if (entry.media_url) {
                    setResolvedMediaUrl(entry.media_url);
                }
            }

            onUrlsResolved?.({
                media_url: entry.media_url ?? null,
                thumbnail_url: entry.thumbnail_url ?? null,
            });

            return entry.media_url ?? null;
        } catch {
            return null;
        }
    }, [sessionId, mediaRef, onUrlsResolved]);

    const runDownload = useCallback(
        async (initialUrl: string) => {
            abortRef.current?.abort();
            const controller = new AbortController();
            abortRef.current = controller;
            const token = ++downloadTokenRef.current;

            setPhase('downloading');
            setProgress({ loaded: 0, total: null, percent: null });

            let url = initialUrl;

            for (let attempt = 0; attempt < 2; attempt += 1) {
                try {
                    const blob = await downloadChatMediaImage(url, {
                        signal: controller.signal,
                        onProgress: (next) => {
                            if (downloadTokenRef.current === token) {
                                setProgress(next);
                            }
                        },
                    });

                    if (downloadTokenRef.current !== token) {
                        return;
                    }

                    if (blobUrlRef.current) {
                        URL.revokeObjectURL(blobUrlRef.current);
                    }

                    const nextBlobUrl = URL.createObjectURL(blob);
                    blobUrlRef.current = nextBlobUrl;
                    setFullBlobUrl(nextBlobUrl);
                    setPhase('complete');
                    return;
                } catch (error) {
                    if (controller.signal.aborted || downloadTokenRef.current !== token) {
                        setPhase('cancelled');
                        return;
                    }

                    const shouldRefresh =
                        attempt === 0 &&
                        error instanceof ChatMediaDownloadError &&
                        (error.status === 401 || error.status === 403);

                    if (shouldRefresh) {
                        const refreshedUrl = await refreshUrls(false);
                        if (refreshedUrl) {
                            url = refreshedUrl;
                            continue;
                        }
                    }

                    setPhase('error');
                    return;
                }
            }
        },
        [refreshUrls],
    );

    useEffect(() => {
        if (!hasSeparateFull || !fullSrc || phase === 'cancelled') {
            return;
        }

        if (phase !== 'idle') {
            return;
        }

        void runDownload(fullSrc);
    }, [hasSeparateFull, fullSrc, phase, runDownload]);

    const handleCancelDownload = useCallback(() => {
        abortRef.current?.abort();
        abortRef.current = null;
        downloadTokenRef.current += 1;
        setPhase('cancelled');
        setProgress(null);
    }, []);

    const handleRetryDownload = useCallback(
        (event: React.MouseEvent) => {
            event.stopPropagation();
            if (!fullSrc) {
                return;
            }
            setPhase('idle');
        },
        [fullSrc],
    );

    const handleThumbLoad = useCallback((event: React.SyntheticEvent<HTMLImageElement>) => {
        const image = event.currentTarget;
        if (image.naturalWidth > 0 && image.naturalHeight > 0) {
            setAspectRatio(image.naturalWidth / image.naturalHeight);
        }
        setThumbReady(true);
    }, []);

    const showWaiting =
        waitingForUrls ||
        (thumbSrc && !thumbReady) ||
        (!thumbSrc && fullSrc && !instantBlob && phase !== 'complete' && !fullBlobUrl);

    const showBlurredThumb = Boolean(thumbSrc && thumbReady && hasSeparateFull && phase !== 'complete');
    const showDownloadUi = hasSeparateFull && phase === 'downloading';
    const showCancelledUi = hasSeparateFull && (phase === 'cancelled' || phase === 'error');
    const displayFullSrc =
        fullBlobUrl ?? (instantBlob ? fullSrc : null) ?? (!hasSeparateFull ? fullSrc : null);

    const imageLoading = eagerLoad ? 'eager' : 'lazy';
    const interactive = phase !== 'downloading';

    return (
        <button
            type="button"
            className="relative block w-full max-w-full touch-manipulation"
            onClick={interactive ? onClick : undefined}
            aria-label={t('chat.mediaLoadingPhoto')}
        >
            <div
                className="relative w-full overflow-hidden rounded-[10px] bg-muted/40"
                style={{
                    aspectRatio: aspectRatio ?? 4 / 5,
                    maxHeight: '18rem',
                }}
            >
                {showWaiting ? (
                    <div className="absolute inset-0 flex items-center justify-center">
                        <Skeleton className="absolute inset-0 rounded-[10px]" />
                    </div>
                ) : null}

                {thumbSrc ? (
                    <img
                        key={thumbSrc}
                        src={thumbSrc}
                        alt=""
                        className={cn(
                            'h-full w-full object-cover transition-opacity duration-300',
                            thumbReady ? 'opacity-100' : 'opacity-0',
                            showBlurredThumb && 'scale-[1.02] blur-lg',
                        )}
                        loading={imageLoading}
                        decoding="async"
                        fetchPriority={eagerLoad ? 'high' : 'auto'}
                        onLoad={handleThumbLoad}
                    />
                ) : null}

                {displayFullSrc && (phase === 'complete' || !hasSeparateFull) ? (
                    <img
                        key={displayFullSrc}
                        src={displayFullSrc}
                        alt=""
                        className={cn(
                            'absolute inset-0 h-full w-full object-cover',
                            hasSeparateFull ? 'animate-in fade-in duration-300' : 'relative',
                        )}
                        loading={imageLoading}
                        decoding="async"
                        fetchPriority={eagerLoad ? 'high' : 'auto'}
                        onLoad={(event) => {
                            const image = event.currentTarget;
                            if (!aspectRatio && image.naturalWidth > 0 && image.naturalHeight > 0) {
                                setAspectRatio(image.naturalWidth / image.naturalHeight);
                            }
                        }}
                    />
                ) : null}

                {showDownloadUi ? (
                    <ChatMediaDownloadRing
                        percent={progress?.percent ?? null}
                        onCancel={handleCancelDownload}
                        ariaLabel={t('chat.cancelMediaDownload')}
                    />
                ) : null}

                {showCancelledUi ? (
                    <div className="pointer-events-auto absolute inset-0 z-20 flex items-center justify-center bg-black/25">
                        <button
                            type="button"
                            onClick={handleRetryDownload}
                            className="rounded-full bg-black/60 px-3 py-1.5 text-xs font-medium text-white backdrop-blur-sm"
                        >
                            {t('chat.retryMediaDownload')}
                        </button>
                    </div>
                ) : null}
            </div>
        </button>
    );
}
