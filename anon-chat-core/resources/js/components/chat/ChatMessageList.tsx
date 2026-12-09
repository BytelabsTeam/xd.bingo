import { memo, useMemo, type ReactNode, type RefObject } from 'react';
import { useVirtualizer } from '@tanstack/react-virtual';
import { Loader2 } from 'lucide-react';
import { ChatBubble, type ChatBubbleMessage } from '@/components/chat/ChatBubble';
import { useBlockChatContextMenu } from '@/hooks/useBlockChatContextMenu';
import type { MessageActionAnchor } from '@/components/chat/ChatMessageActionMenu';
import { ChatDateSeparator } from '@/components/chat/ChatDateSeparator';
import {
    buildChatListRenderItems,
    estimateChatListItemSize,
} from '@/lib/chat-message-list-items';
import { cn } from '@/lib/utils';

interface ChatMessageListProps {
    listRef: RefObject<HTMLDivElement | null>;
    topSentinelRef?: RefObject<HTMLDivElement | null>;
    bottomRef: RefObject<HTMLDivElement | null>;
    messages: ChatBubbleMessage[];
    sessionId?: number | null;
    locale: string;
    systemLabel: string;
    formatDayLabel: (iso: string) => string;
    loadingMore: boolean;
    scrollbarVisible: boolean;
    headerInset?: boolean;
    scrollToBottomSlot?: ReactNode;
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
    actionTarget?: MessageActionAnchor | null;
    deletingKeys?: Set<string>;
}

function messageDeletionKey(message: ChatBubbleMessage): string | null {
    if (message.client_message_id) {
        return `c:${message.client_message_id}`;
    }
    if (message.id > 0) {
        return `i:${message.id}`;
    }
    return null;
}

export function ChatMessageList({
    listRef,
    topSentinelRef,
    bottomRef,
    messages,
    sessionId,
    locale,
    systemLabel,
    formatDayLabel,
    loadingMore,
    scrollbarVisible,
    headerInset = false,
    scrollToBottomSlot,
    onReply,
    onRemoveReaction,
    onOpenActions,
    onOpenTimedMedia,
    onOpenPhoto,
    onOpenVideo,
    onRetryFailed,
    onMediaUrlsResolved,
    openingTimedMediaMessageId,
    actionTarget,
    deletingKeys,
}: ChatMessageListProps) {
    useBlockChatContextMenu(listRef, true, [messages.length]);

    const renderItems = useMemo(
        () => buildChatListRenderItems(messages, formatDayLabel),
        [messages, formatDayLabel],
    );

    const virtualizer = useVirtualizer({
        count: renderItems.length,
        getScrollElement: () => listRef.current,
        estimateSize: (index) => estimateChatListItemSize(renderItems[index]!),
        overscan: 8,
        getItemKey: (index) => renderItems[index]!.key,
    });

    const virtualItems = virtualizer.getVirtualItems();

    return (
        <div className="relative min-h-0 flex-1">
            <div
                ref={listRef}
                className={cn(
                    'chat-scrollbar chat-thread-messages h-full min-h-0 overflow-y-auto overscroll-contain',
                    headerInset && 'pt-[calc(52px+env(safe-area-inset-top,0px))]',
                    scrollbarVisible && 'chat-scrollbar--visible',
                )}
            >
                {loadingMore && (
                    <div className="flex justify-center py-3">
                        <Loader2 className="h-5 w-5 animate-spin text-muted-foreground" />
                    </div>
                )}

                <div className="flex min-h-full flex-col justify-end">
                    <div className="relative flex flex-col py-2">
                        <div ref={topSentinelRef} className="h-px w-full shrink-0" aria-hidden />
                        <div
                            style={{
                                height: `${virtualizer.getTotalSize()}px`,
                                width: '100%',
                                position: 'relative',
                            }}
                        >
                            {virtualItems.map((virtualRow) => {
                                const item = renderItems[virtualRow.index]!;
                                return (
                                    <div
                                        key={item.key}
                                        data-index={virtualRow.index}
                                        ref={virtualizer.measureElement}
                                        style={{
                                            position: 'absolute',
                                            top: 0,
                                            left: 0,
                                            width: '100%',
                                            transform: `translateY(${virtualRow.start}px)`,
                                        }}
                                    >
                                        {item.type === 'date' ? (
                                            <ChatDateSeparator label={item.label} />
                                        ) : (
                                            <div
                                                className={cn(
                                                    (() => {
                                                        const key = messageDeletionKey(item.message);
                                                        return key && deletingKeys?.has(key)
                                                            ? 'chat-message-delete-out'
                                                            : undefined;
                                                    })(),
                                                )}
                                            >
                                            <ChatBubble
                                                message={item.message}
                                                sessionId={sessionId}
                                                locale={locale}
                                                systemLabel={systemLabel}
                                                isFirstInGroup={item.isFirstInGroup}
                                                isLastInGroup={item.isLastInGroup}
                                                isActionTarget={
                                                    actionTarget?.message.id === item.message.id
                                                }
                                                onReply={
                                                    item.message.content_type !== 'System'
                                                        ? onReply
                                                        : undefined
                                                }
                                                onOpenActions={
                                                    item.message.content_type !== 'System'
                                                        ? onOpenActions
                                                        : undefined
                                                }
                                                onRemoveReaction={
                                                    item.message.content_type !== 'System'
                                                        ? onRemoveReaction
                                                        : undefined
                                                }
                                                onOpenTimedMedia={onOpenTimedMedia}
                                                onOpenPhoto={onOpenPhoto}
                                                onOpenVideo={onOpenVideo}
                                                onRetryFailed={onRetryFailed}
                                                onMediaUrlsResolved={onMediaUrlsResolved}
                                                openingTimedMediaMessageId={
                                                    openingTimedMediaMessageId
                                                }
                                            />
                                            </div>
                                        )}
                                    </div>
                                );
                            })}
                        </div>
                    </div>
                    <div ref={bottomRef} className="h-px shrink-0" aria-hidden />
                </div>
            </div>
            {scrollToBottomSlot}
        </div>
    );
}
