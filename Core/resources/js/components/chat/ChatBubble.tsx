import { memo, useCallback, useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { ChatBubbleReplyQuote } from '@/components/chat/ChatBubbleReplyQuote';
import { ChatMessageReactions } from '@/components/chat/ChatMessageReactions';
import { ChatSendStatus } from '@/components/chat/ChatSendStatus';
import { ChatSwipeReplyHint } from '@/components/chat/ChatSwipeReplyHint';
import { cn, formatTime } from '@/lib/utils';
import { useMessageLongPress } from '@/hooks/useMessageLongPress';
import { useMessageReplyGesture } from '@/hooks/useMessageReplyGesture';
import { ChatMediaContent } from '@/components/chat/ChatMediaContent';
import { ChatGameSystemMessage } from '@/components/chat/game/ChatGameSystemMessage';
import { isGameSystemMessage } from '@/lib/game-ui';
import type {
    ChatMessageReactionGroup,
    MediaKind,
    MediaState,
    MediaViewMode,
    MessageContentType,
    MediaRecipientState,
    ChatSendStatus as ChatSendStatusType,
} from '@/types/api';

export interface ChatBubbleMessage {
    id: number;
    sender_id: number | null;
    content_type: MessageContentType;
    body: string | null;
    media_kind?: MediaKind | null;
    media_ref?: string | null;
    media_url?: string | null;
    thumbnail_url?: string | null;
    media_view_mode?: MediaViewMode;
    media_view_duration_seconds?: number | null;
    media_state?: MediaState | null;
    media_recipient_state?: MediaRecipientState | null;
    system_event: string | null;
    created_at: string;
    edited_at?: string | null;
    is_edited?: boolean;
    isOwn: boolean;
    typing?: boolean;
    reactions?: ChatMessageReactionGroup[];
    read_state?: 'sent' | 'read';
    is_read?: boolean;
    send_status?: ChatSendStatusType;
    send_error?: string | null;
    client_message_id?: string;
    eagerImageLoad?: boolean;
    metadata?: Record<string, unknown> | null;
    reply_to?: {
        id: number;
        sender_id: number | null;
        body: string | null;
        content_type: MessageContentType;
        isFromSelf?: boolean;
    } | null;
}

interface ChatBubbleProps {
    message: ChatBubbleMessage;
    sessionId?: number | null;
    locale: string;
    systemLabel: string;
    isFirstInGroup: boolean;
    isLastInGroup: boolean;
    isActionTarget?: boolean;
    onReply?: (message: ChatBubbleMessage) => void;
    onRemoveReaction?: (message: ChatBubbleMessage) => void;
    onOpenActions?: (
        message: ChatBubbleMessage,
        anchorEl: HTMLElement,
        layout: { isFirstInGroup: boolean; isLastInGroup: boolean },
    ) => void;
    onOpenTimedMedia?: (message: ChatBubbleMessage) => void;
    onOpenPhoto?: (message: ChatBubbleMessage) => void;
    onOpenVideo?: (message: ChatBubbleMessage) => void;
    onRetryFailed?: (message: ChatBubbleMessage) => void;
    onMediaUrlsResolved?: (
        mediaRef: string,
        urls: { media_url: string | null; thumbnail_url: string | null },
    ) => void;
    openingTimedMediaMessageId?: number | null;
}

function ChatBubbleInner({
    message,
    sessionId,
    locale,
    systemLabel,
    isFirstInGroup,
    isLastInGroup,
    isActionTarget = false,
    onReply,
    onRemoveReaction,
    onOpenActions,
    onOpenTimedMedia,
    onOpenPhoto,
    onOpenVideo,
    onRetryFailed,
    onMediaUrlsResolved,
    openingTimedMediaMessageId,
}: ChatBubbleProps) {
    const { t } = useTranslation();
    const bubbleRef = useRef<HTMLDivElement>(null);
    const bubbleSurfaceRef = useRef<HTMLDivElement>(null);
    const [messageRoot, setMessageRoot] = useState<HTMLDivElement | null>(null);
    const canReply = message.content_type !== 'System' && Boolean(onReply);
    const canInteract = message.content_type !== 'System' && Boolean(onOpenActions);

    const openActions = useCallback(() => {
        const anchor = bubbleSurfaceRef.current ?? bubbleRef.current;
        if (!anchor || !onOpenActions) {
            return;
        }
        onOpenActions(message, anchor, { isFirstInGroup, isLastInGroup });
    }, [message, onOpenActions, isFirstInGroup, isLastInGroup]);

    const longPress = useMessageLongPress({
        enabled: canInteract && !isActionTarget,
        rootEl: messageRoot,
        bubbleElRef: bubbleSurfaceRef,
        onLongPress: openActions,
    });

    const { offset, swiping, replySwipeProgress, showReplyHint, swipeEnabled, doubleClickEnabled, rowProps } =
        useMessageReplyGesture({
            enabled: canReply && !isActionTarget,
            isOwn: message.isOwn,
            onReply: onReply ? () => onReply(message) : undefined,
        });

    const mergePointer = <E extends React.PointerEvent<HTMLDivElement>>(
        ours: (e: E) => void,
        theirs?: (e: E) => void,
    ) => {
        return (e: E) => {
            ours(e);
            if (!longPress.longPressActive.current) {
                theirs?.(e);
            }
        };
    };

    const menuHandlers = canInteract ? longPress.menuHandlers : {};

    const rowPointerHandlers = canInteract
        ? {
              onPointerDown: mergePointer(
                  longPress.pointerHandlers.onPointerDown,
                  swipeEnabled ? rowProps.onPointerDown : undefined,
              ),
              onPointerMove: mergePointer(
                  longPress.pointerHandlers.onPointerMove,
                  swipeEnabled ? rowProps.onPointerMove : undefined,
              ),
              onPointerUp: mergePointer(
                  longPress.pointerHandlers.onPointerUp,
                  swipeEnabled ? rowProps.onPointerUp : undefined,
              ),
              onPointerCancel: mergePointer(
                  longPress.pointerHandlers.onPointerCancel,
                  swipeEnabled ? rowProps.onPointerCancel : undefined,
              ),
              onDoubleClick: doubleClickEnabled ? rowProps.onDoubleClick : undefined,
          }
        : doubleClickEnabled
          ? { onDoubleClick: rowProps.onDoubleClick }
          : {};

    if (message.content_type === 'System') {
        if (isGameSystemMessage(message.system_event)) {
            return (
                <ChatGameSystemMessage
                    body={message.body}
                    systemEvent={message.system_event}
                    metadata={message.metadata}
                    locale={locale}
                />
            );
        }

        const meta = message.metadata ?? {};
        const localizedBody =
            locale === 'fa'
                ? (typeof meta.body_fa === 'string' ? meta.body_fa : null)
                : (typeof meta.body_en === 'string' ? meta.body_en : null);

        return (
            <div className="flex justify-center py-1">
                <span className="rounded-full bg-muted/80 px-3 py-1 text-xs font-medium text-muted-foreground backdrop-blur-sm">
                    {localizedBody ?? message.body ?? message.system_event ?? systemLabel}
                </span>
            </div>
        );
    }

    const time = formatTime(message.created_at, locale);
    const editedLabel = message.is_edited ? (
        <span className="me-0.5 font-normal opacity-90">{t('chat.edited')}</span>
    ) : null;
    const showSendStatus = message.isOwn && isLastInGroup;
    const sendStatusNode = showSendStatus ? (
        <ChatSendStatus
            sendStatus={message.send_status}
            readState={message.send_status === 'failed' ? undefined : message.read_state}
            className="ms-0.5"
        />
    ) : null;
    const failedSend = message.isOwn && message.send_status === 'failed';

    const isMediaMessage =
        message.content_type === 'Media' && message.media_kind != null;

    const handleFailedRetry = () => {
        if (failedSend && onRetryFailed) {
            onRetryFailed(message);
        }
    };

    return (
        <div
            ref={setMessageRoot}
            data-chat-message-root
            data-message-id={message.id}
            className={cn(
                'relative flex w-full flex-col touch-pan-y px-1 transition-opacity duration-200',
                !isFirstInGroup && 'mt-0.5',
                isActionTarget && 'opacity-0',
                failedSend && 'cursor-pointer',
            )}
            {...menuHandlers}
            onClick={failedSend ? handleFailedRetry : undefined}
            role={failedSend ? 'button' : undefined}
            aria-label={failedSend ? t('chat.sendFailed') : undefined}
        >
            <div
                className={cn(
                    'chat-message-row relative touch-pan-y',
                    swiping && 'select-none',
                    (canInteract || doubleClickEnabled) && 'cursor-default',
                )}
                {...rowPointerHandlers}
            >
                {showReplyHint && (
                    <ChatSwipeReplyHint progress={replySwipeProgress} dragging={swiping} />
                )}

                <div
                    ref={bubbleRef}
                    className={cn(
                        'chat-message-interactive relative w-fit max-w-[min(82%,320px)]',
                        message.isOwn ? 'chat-message-align-own' : 'chat-message-align-partner',
                        swiping && 'transition-none will-change-transform',
                        offset !== 0 && 'shadow-md',
                    )}
                    dir="auto"
                    style={offset !== 0 ? { transform: `translateX(${offset}px)` } : undefined}
                >
                    {isMediaMessage ? (
                        <div ref={bubbleSurfaceRef} data-message-bubble className="w-full">
                            {message.reply_to && (
                                <div className="mb-1 px-1">
                                    <ChatBubbleReplyQuote
                                        reply={message.reply_to}
                                        bubbleIsOwn={message.isOwn}
                                    />
                                </div>
                            )}
                            <ChatMediaContent
                                sessionId={sessionId}
                                mediaRef={message.media_ref}
                                mediaUrl={message.media_url}
                                thumbnailUrl={message.thumbnail_url}
                                mediaKind={message.media_kind!}
                                caption={message.body}
                                isOwn={message.isOwn}
                                isFirstInGroup={isFirstInGroup}
                                isLastInGroup={isLastInGroup}
                                locale={locale}
                                createdAt={message.created_at}
                                isEdited={Boolean(message.is_edited)}
                                readReceipt={sendStatusNode}
                                mediaState={message.media_state}
                                mediaViewMode={message.media_view_mode}
                                mediaViewDurationSeconds={message.media_view_duration_seconds}
                                mediaRecipientState={message.media_recipient_state}
                                eagerImageLoad={message.eagerImageLoad}
                                restrictedMediaOpening={openingTimedMediaMessageId === message.id}
                                onOpenTimedMedia={
                                    onOpenTimedMedia
                                        ? () => onOpenTimedMedia(message)
                                        : undefined
                                }
                                onOpenPhoto={
                                    onOpenPhoto ? () => onOpenPhoto(message) : undefined
                                }
                                onOpenVideo={
                                    onOpenVideo ? () => onOpenVideo(message) : undefined
                                }
                                onUrlsResolved={
                                    message.media_ref && onMediaUrlsResolved
                                        ? (urls) => onMediaUrlsResolved(message.media_ref!, urls)
                                        : undefined
                                }
                            />
                        </div>
                    ) : (
                        <div
                            ref={bubbleSurfaceRef}
                            data-message-bubble
                            className={cn(
                                'relative px-3 py-2 text-[15px] leading-[1.35] shadow-sm',
                                message.isOwn ? 'chat-message-hold-own' : 'chat-message-hold-partner',
                                message.isOwn
                                    ? cn(
                                          'bg-brand text-white',
                                          isFirstInGroup ? 'rounded-t-2xl' : 'rounded-t-lg',
                                          isLastInGroup ? 'rounded-be-md rounded-bs-2xl' : 'rounded-b-lg',
                                      )
                                    : cn(
                                          'bg-card text-foreground ring-1 ring-border',
                                          isFirstInGroup ? 'rounded-t-2xl' : 'rounded-t-lg',
                                          isLastInGroup ? 'rounded-bs-md rounded-be-2xl' : 'rounded-b-lg',
                                      ),
                            )}
                        >
                            {message.reply_to && (
                                <ChatBubbleReplyQuote
                                    reply={message.reply_to}
                                    bubbleIsOwn={message.isOwn}
                                />
                            )}
                            {message.typing && !message.body ? (
                                <span className="flex items-center gap-1 pe-14 py-0.5">
                                    <span className="inline-block h-2 w-2 animate-bounce rounded-full bg-current opacity-60 [animation-delay:0ms]" />
                                    <span className="inline-block h-2 w-2 animate-bounce rounded-full bg-current opacity-60 [animation-delay:150ms]" />
                                    <span className="inline-block h-2 w-2 animate-bounce rounded-full bg-current opacity-60 [animation-delay:300ms]" />
                                </span>
                            ) : (
                                <p className="pointer-events-none select-none whitespace-pre-wrap break-words pe-16">
                                    {message.body}
                                    {message.typing && <span className="animate-pulse">▌</span>}
                                </p>
                            )}
                            <span
                                className={cn(
                                    'pointer-events-none absolute bottom-1.5 end-2.5 inline-flex select-none items-center gap-0.5 text-[11px] leading-none tabular-nums',
                                    message.isOwn ? 'text-white/65' : 'text-muted-foreground',
                                )}
                            >
                                {editedLabel}
                                {time}
                                {sendStatusNode}
                            </span>
                        </div>
                    )}
                </div>
            </div>

            {message.reactions && message.reactions.length > 0 && (
                <div className="chat-message-row">
                    <div
                        className={cn(
                            'w-fit max-w-[min(82%,320px)]',
                            message.isOwn ? 'chat-message-align-own' : 'chat-message-align-partner',
                        )}
                    >
                        <ChatMessageReactions
                            reactions={message.reactions}
                            isOwn={message.isOwn}
                            onToggleOwn={
                                onRemoveReaction ? () => onRemoveReaction(message) : undefined
                            }
                        />
                    </div>
                </div>
            )}
        </div>
    );
}

function bubblePropsEqual(prev: ChatBubbleProps, next: ChatBubbleProps): boolean {
    const a = prev.message;
    const b = next.message;
    return (
        a.id === b.id &&
        a.send_status === b.send_status &&
        a.body === b.body &&
        a.is_edited === b.is_edited &&
        a.edited_at === b.edited_at &&
        a.read_state === b.read_state &&
        a.is_read === b.is_read &&
        a.media_state === b.media_state &&
        a.media_url === b.media_url &&
        a.thumbnail_url === b.thumbnail_url &&
        a.media_ref === b.media_ref &&
        JSON.stringify(a.reactions) === JSON.stringify(b.reactions) &&
        prev.isActionTarget === next.isActionTarget &&
        prev.openingTimedMediaMessageId === next.openingTimedMediaMessageId &&
        prev.isFirstInGroup === next.isFirstInGroup &&
        prev.isLastInGroup === next.isLastInGroup &&
        a.eagerImageLoad === b.eagerImageLoad
    );
}

export const ChatBubble = memo(ChatBubbleInner, bubblePropsEqual);
