import { Clock, Eye, Film, ImageIcon, Sparkles } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { cn } from '@/lib/utils';
import type { MediaKind, MediaRecipientState, MediaState, MediaViewMode } from '@/types/api';

interface ChatRestrictedMediaPreviewProps {
    mediaKind: MediaKind;
    mediaUrl?: string | null;
    thumbnailUrl?: string | null;
    mediaState?: MediaState | null;
    mediaViewMode?: MediaViewMode;
    mediaViewDurationSeconds?: number | null;
    mediaRecipientState?: MediaRecipientState | null;
    isOwn: boolean;
    opening?: boolean;
    onOpen?: () => void;
}

export function ChatRestrictedMediaPreview({
    mediaKind,
    mediaUrl,
    thumbnailUrl,
    mediaState,
    mediaViewMode,
    mediaViewDurationSeconds,
    mediaRecipientState,
    isOwn,
    opening = false,
    onOpen,
}: ChatRestrictedMediaPreviewProps) {
    const { t } = useTranslation();
    const isVideo = mediaKind === 'Video';
    const isViewOnce = mediaViewMode === 'ViewOnce';
    const isTimed = mediaViewMode === 'TimedCountdown';
    const expired =
        mediaState === 'expired' || (isOwn && mediaRecipientState === 'expired');
    const locked = mediaState === 'locked';
    const activelyViewing = !isOwn && mediaState === 'open';
    const canOpen =
        Boolean(onOpen) &&
        !expired &&
        !opening &&
        (!isOwn
            ? locked || activelyViewing
            : Boolean(mediaUrl) && mediaRecipientState !== 'expired');
    const partnerExpired = isOwn && mediaRecipientState === 'expired';
    const partnerOpened = isOwn && mediaRecipientState === 'open' && !partnerExpired;
    const previewImageSrc = thumbnailUrl ?? mediaUrl ?? null;

    const ModeIcon = isViewOnce ? Eye : isTimed ? Clock : Sparkles;

    return (
        <button
            type="button"
            aria-disabled={!canOpen}
            onClick={canOpen ? onOpen : undefined}
            className={cn(
                'relative block w-full overflow-hidden rounded-[10px] text-start touch-manipulation',
                isVideo ? 'aspect-video max-h-72' : 'aspect-[4/5] max-h-72',
                canOpen ? 'cursor-pointer active:scale-[0.99]' : 'cursor-default',
                expired && 'opacity-90',
            )}
        >
            {isOwn && previewImageSrc && !expired ? (
                <>
                    {isVideo ? (
                        <video
                            src={mediaUrl ?? undefined}
                            className="h-full w-full object-cover"
                            preload="metadata"
                            muted
                            playsInline
                        />
                    ) : (
                        <img
                            src={previewImageSrc}
                            alt=""
                            className="h-full w-full object-cover"
                            loading="lazy"
                        />
                    )}
                    <div className="absolute inset-0 bg-gradient-to-t from-black/55 via-black/10 to-black/20" />
                </>
            ) : (
                <div
                    className={cn(
                        'flex h-full min-h-[160px] w-full flex-col items-center justify-center gap-3 px-4',
                        expired
                            ? 'bg-muted/70'
                            : 'bg-gradient-to-br from-brand/15 via-muted/70 to-brand/10',
                    )}
                >
                    <span
                        className={cn(
                            'flex h-14 w-14 items-center justify-center rounded-full',
                            expired ? 'bg-muted text-muted-foreground' : 'bg-brand/15 text-brand',
                        )}
                    >
                        {expired ? (
                            isVideo ? (
                                <Film className="h-7 w-7" />
                            ) : (
                                <ImageIcon className="h-7 w-7" />
                            )
                        ) : (
                            <ModeIcon className="h-7 w-7" />
                        )}
                    </span>
                    <div className="space-y-1 text-center">
                        <p className="text-sm font-semibold text-foreground">
                            {expired
                                ? isVideo
                                    ? t('chat.mediaExpiredVideo')
                                    : t('chat.mediaExpiredPhoto')
                                : isViewOnce
                                  ? t('chat.restrictedViewOnceTitle')
                                  : isTimed
                                    ? t('chat.restrictedTimedTitle', {
                                          seconds: mediaViewDurationSeconds ?? '…',
                                      })
                                    : isVideo
                                      ? t('chat.tapToViewVideo')
                                      : t('chat.tapToViewPhoto')}
                        </p>
                        <p className="text-xs text-muted-foreground">
                            {expired
                                ? isOwn
                                    ? t('chat.restrictedSenderExpiredHint')
                                    : t('chat.restrictedMediaExpiredHint')
                                : isOwn
                                  ? partnerOpened
                                        ? t('chat.restrictedPartnerViewingHint')
                                        : activelyViewing
                                          ? t('chat.restrictedTimedResumeHint')
                                          : t('chat.restrictedSenderHint')
                                  : isViewOnce
                                    ? t('chat.restrictedViewOnceHint')
                                    : activelyViewing
                                      ? t('chat.restrictedTimedResumeHint')
                                      : t('chat.restrictedTimedHint', {
                                            seconds: mediaViewDurationSeconds ?? '…',
                                        })}
                        </p>
                    </div>
                </div>
            )}

            {!expired && mediaViewMode && mediaViewMode !== 'Normal' ? (
                <span className="absolute start-2 top-2 inline-flex items-center gap-1 rounded-full bg-black/60 px-2.5 py-1 text-[11px] font-medium text-white backdrop-blur-sm">
                    {isTimed ? (
                        <>
                            <Clock className="h-3.5 w-3.5" />
                            {mediaViewDurationSeconds ?? '…'}s
                        </>
                    ) : (
                        <>
                            <Eye className="h-3.5 w-3.5" />
                            {t('chat.viewOnce')}
                        </>
                    )}
                </span>
            ) : null}

            {isOwn && partnerExpired && !expired ? (
                <span className="absolute bottom-2 start-2 rounded-full bg-black/55 px-2.5 py-1 text-[11px] font-medium text-white backdrop-blur-sm">
                    {t('chat.restrictedPartnerExpiredBadge')}
                </span>
            ) : null}

            {canOpen && !isOwn ? (
                <span className="pointer-events-none absolute inset-x-0 bottom-0 bg-gradient-to-t from-black/70 to-transparent px-3 pb-3 pt-10 text-center text-xs font-medium text-white">
                    {opening
                        ? t('chat.openingRestrictedMedia')
                        : activelyViewing
                          ? t('chat.tapToResumeRestrictedMedia')
                          : t('chat.tapToOpenRestrictedMedia')}
                </span>
            ) : null}

            {canOpen && isOwn ? (
                <span className="pointer-events-none absolute inset-x-0 bottom-0 bg-gradient-to-t from-black/70 to-transparent px-3 pb-3 pt-10 text-center text-xs font-medium text-white">
                    {t('chat.tapToPreviewOwnRestrictedMedia')}
                </span>
            ) : null}
        </button>
    );
}
