import { Clock, Eye, ImageIcon } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { cn } from '@/lib/utils';
import type { MediaKind, MediaState, MediaViewMode } from '@/types/api';

interface ChatPhotoThumbnailProps {
    mediaKind: MediaKind;
    mediaUrl?: string | null;
    mediaState?: MediaState | null;
    mediaViewMode?: MediaViewMode;
    mediaViewDurationSeconds?: number | null;
    isOwn: boolean;
    onOpen?: () => void;
}

export function ChatPhotoThumbnail({
    mediaKind,
    mediaUrl,
    mediaState,
    mediaViewMode,
    mediaViewDurationSeconds,
    isOwn,
    onOpen,
}: ChatPhotoThumbnailProps) {
    const { t } = useTranslation();
    const isVideo = mediaKind === 'Video';
    const locked = mediaState === 'locked';
    const expired = mediaState === 'expired';
    const canOpen = !expired && !isOwn && locked && onOpen;
    const showImage = mediaUrl && !locked && !expired;

    return (
        <button
            type="button"
            disabled={!canOpen && !showImage}
            onClick={canOpen ? onOpen : undefined}
            className={cn(
                'relative block w-full overflow-hidden rounded-[10px] text-start',
                isVideo ? 'aspect-video' : 'aspect-[4/5] max-h-72',
                (canOpen || showImage) && 'cursor-pointer',
                !canOpen && !showImage && 'cursor-default',
            )}
        >
            {showImage ? (
                isVideo ? (
                    <video
                        src={mediaUrl}
                        className="h-full w-full object-cover"
                        preload="metadata"
                        muted
                        playsInline
                    />
                ) : (
                    <img src={mediaUrl} alt="" className="h-full w-full object-cover" loading="lazy" />
                )
            ) : (
                <div
                    className={cn(
                        'flex h-full min-h-[140px] w-full flex-col items-center justify-center gap-2 bg-muted/60',
                        expired && 'opacity-80',
                    )}
                >
                    {expired ? (
                        <>
                            <Eye className="h-8 w-8 text-muted-foreground/70" />
                            <span className="text-sm text-muted-foreground">
                                {isVideo ? t('chat.mediaExpiredVideo') : t('chat.mediaExpiredPhoto')}
                            </span>
                        </>
                    ) : (
                        <>
                            <ImageIcon className="h-8 w-8 text-muted-foreground/70" />
                            <span className="text-sm font-medium text-muted-foreground">
                                {isVideo ? t('chat.tapToViewVideo') : t('chat.tapToViewPhoto')}
                            </span>
                        </>
                    )}
                </div>
            )}

            {locked && !expired && mediaViewMode && mediaViewMode !== 'Normal' && (
                <span className="absolute start-2 top-2 inline-flex items-center gap-1 rounded-full bg-black/55 px-2 py-0.5 text-[11px] text-white backdrop-blur-sm">
                    {mediaViewMode === 'TimedCountdown' ? (
                        <>
                            <Clock className="h-3 w-3" />
                            {mediaViewDurationSeconds ?? '…'}s
                        </>
                    ) : (
                        <>
                            <Eye className="h-3 w-3" />
                            {t('chat.viewOnce')}
                        </>
                    )}
                </span>
            )}
        </button>
    );
}
