import { ChatBubbleMediaShell } from '@/components/chat/ChatBubbleMediaShell';
import { ChatDocumentBubble } from '@/components/chat/ChatDocumentBubble';
import { ChatProgressiveImage } from '@/components/chat/ChatProgressiveImage';
import { ChatRestrictedMediaPreview } from '@/components/chat/ChatRestrictedMediaPreview';
import { ChatVideoPreviewCard } from '@/components/chat/ChatVideoPreviewCard';
import { ChatReadReceipt } from '@/components/chat/ChatReadReceipt';
import { ChatVoiceBubble } from '@/components/chat/ChatVoiceBubble';
import { cn, formatTime } from '@/lib/utils';
import type { MediaKind, MediaRecipientState, MediaState, MediaViewMode } from '@/types/api';
import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';

interface ChatMediaContentProps {
    sessionId?: number | null;
    mediaRef?: string | null;
    mediaUrl?: string | null;
    thumbnailUrl?: string | null;
    mediaKind: MediaKind;
    caption?: string | null;
    isOwn: boolean;
    isFirstInGroup: boolean;
    isLastInGroup: boolean;
    locale: string;
    createdAt: string;
    isEdited?: boolean;
    readReceipt?: ReactNode;
    mediaState?: MediaState | null;
    mediaViewMode?: MediaViewMode;
    mediaViewDurationSeconds?: number | null;
    mediaRecipientState?: MediaRecipientState | null;
    restrictedMediaOpening?: boolean;
    eagerImageLoad?: boolean;
    onOpenTimedMedia?: () => void;
    onOpenPhoto?: () => void;
    onOpenVideo?: () => void;
    onUrlsResolved?: (urls: { media_url: string | null; thumbnail_url: string | null }) => void;
}

export function ChatMediaContent({
    sessionId,
    mediaRef,
    mediaUrl,
    thumbnailUrl,
    mediaKind,
    caption,
    isOwn,
    isFirstInGroup,
    isLastInGroup,
    locale,
    createdAt,
    isEdited = false,
    readReceipt,
    mediaState,
    mediaViewMode,
    mediaViewDurationSeconds,
    mediaRecipientState,
    restrictedMediaOpening = false,
    eagerImageLoad = false,
    onOpenTimedMedia,
    onOpenPhoto,
    onOpenVideo,
    onUrlsResolved,
}: ChatMediaContentProps) {
    const { t } = useTranslation();
    const time = formatTime(createdAt, locale);
    const meta = (
        <>
            {isEdited ? <span className="me-0.5 font-normal opacity-90">{t('chat.edited')}</span> : null}
            {time}
            {readReceipt}
        </>
    );

    if (mediaKind === 'Voice') {
        return (
            <ChatBubbleMediaShell
                isOwn={isOwn}
                isFirstInGroup={isFirstInGroup}
                isLastInGroup={isLastInGroup}
                caption={caption}
                meta={meta}
                variant="voice"
            >
                {mediaUrl ? <ChatVoiceBubble mediaUrl={mediaUrl} isOwn={isOwn} /> : null}
            </ChatBubbleMediaShell>
        );
    }

    if (mediaKind === 'Document') {
        return (
            <ChatBubbleMediaShell
                isOwn={isOwn}
                isFirstInGroup={isFirstInGroup}
                isLastInGroup={isLastInGroup}
                caption={caption}
                meta={meta}
                variant="document"
            >
                {mediaUrl ? <ChatDocumentBubble mediaUrl={mediaUrl} isOwn={isOwn} /> : null}
            </ChatBubbleMediaShell>
        );
    }

    const isRestrictedMode = Boolean(mediaViewMode && mediaViewMode !== 'Normal');
    const isRecipientRestricted =
        !isOwn &&
        isRestrictedMode &&
        (mediaState === 'locked' || mediaState === 'open' || mediaState === 'expired');
    const isSenderRestricted = isOwn && isRestrictedMode;
    const showRestrictedPreview = isRecipientRestricted || isSenderRestricted;

    const showInlineImage =
        mediaKind === 'Image' &&
        !showRestrictedPreview &&
        mediaState !== 'locked' &&
        mediaState !== 'expired' &&
        (Boolean(mediaRef) || thumbnailUrl || mediaUrl);

    const showVideoPreview =
        mediaKind === 'Video' &&
        !showRestrictedPreview &&
        mediaState !== 'locked' &&
        mediaState !== 'expired' &&
        (Boolean(mediaRef) || mediaUrl);

    return (
        <ChatBubbleMediaShell
            isOwn={isOwn}
            isFirstInGroup={isFirstInGroup}
            isLastInGroup={isLastInGroup}
            caption={caption}
            meta={meta}
            variant="media"
        >
            {showRestrictedPreview ? (
                <ChatRestrictedMediaPreview
                    mediaKind={mediaKind}
                    mediaUrl={mediaUrl}
                    thumbnailUrl={thumbnailUrl}
                    mediaState={
                        isOwn
                            ? mediaRecipientState === 'expired' || mediaState === 'expired'
                                ? 'expired'
                                : null
                            : mediaState
                    }
                    mediaViewMode={mediaViewMode}
                    mediaViewDurationSeconds={mediaViewDurationSeconds}
                    mediaRecipientState={mediaRecipientState}
                    isOwn={isOwn}
                    opening={restrictedMediaOpening}
                    onOpen={
                        isOwn
                            ? mediaKind === 'Video'
                                ? onOpenVideo
                                : onOpenPhoto
                            : onOpenTimedMedia
                    }
                />
            ) : showInlineImage ? (
                <ChatProgressiveImage
                    sessionId={sessionId}
                    mediaRef={mediaRef}
                    thumbnailUrl={thumbnailUrl}
                    mediaUrl={mediaUrl}
                    eagerLoad={eagerImageLoad}
                    onClick={onOpenPhoto}
                    onUrlsResolved={onUrlsResolved}
                />
            ) : showVideoPreview ? (
                <ChatVideoPreviewCard
                    mediaRef={mediaRef}
                    mediaUrl={mediaUrl}
                    onClick={onOpenVideo}
                />
            ) : null}
        </ChatBubbleMediaShell>
    );
}

export function ChatMediaMetaOverlay({
    locale,
    createdAt,
    isOwn,
    isEdited = false,
    readReceipt,
    className,
}: {
    locale: string;
    createdAt: string;
    isOwn: boolean;
    isEdited?: boolean;
    readReceipt?: ReactNode;
    className?: string;
}) {
    const { t } = useTranslation();
    const time = formatTime(createdAt, locale);

    return (
        <span
            className={cn(
                'pointer-events-none inline-flex select-none items-center gap-0.5 text-[11px] leading-none tabular-nums',
                isOwn ? 'text-white/65' : 'text-muted-foreground',
                className,
            )}
        >
            {isEdited ? <span className="me-0.5 font-normal opacity-90">{t('chat.edited')}</span> : null}
            {time}
            {readReceipt}
        </span>
    );
}
