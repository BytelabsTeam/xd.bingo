import { forwardRef, useCallback, useEffect, useImperativeHandle, useMemo, useRef, useState } from 'react';
import { IconChevronDown, IconClose, IconRetry, IconTrash } from '@/components/ui/AppIcon';
import { useRegisterBackLayer } from '@/platform/telegram/useTelegramBackLayers';
import { dayKey, formatDay } from '../lib/format';
import { findFirstUnreadMessageId } from '../lib/unread';
import type { ChatMessage } from '../types';
import { MessageActionMenu } from './MessageActionMenu';
import { MessageBubble } from './MessageBubble';

const AT_BOTTOM_THRESHOLD = 120;
const LOAD_OLDER_THRESHOLD = 60;

interface MessageListProps {
    messages: ChatMessage[];
    currentUserId: number | null;
    sessionKey: number;
    initialUnreadCount: number;
    onReact: (message: ChatMessage, emoji: string) => void;
    onRemoveReaction?: (message: ChatMessage) => void;
    onReply: (message: ChatMessage) => void;
    onOpenTimed: (message: ChatMessage) => void;
    onLoadOlder: () => void;
    onMediaLoadError?: (message: ChatMessage) => void;
    onRetryFailed?: (message: ChatMessage) => void;
    onDeleteFailed?: (message: ChatMessage) => void;
    onDeleteForEveryone?: (message: ChatMessage) => void;
    onEdit?: (message: ChatMessage) => void;
    onAtBottomChange?: (atBottom: boolean) => void;
    onJumpToBottom?: () => void;
    searchQuery?: string;
    activeSearchMessageId?: number | null;
    searchHitIds?: ReadonlySet<number>;
}

export interface MessageListHandle {
    scrollToBottom: (behavior?: ScrollBehavior) => void;
    scrollToMessage: (messageId: number, behavior?: ScrollBehavior) => void;
}

function isNearBottom(el: HTMLElement): boolean {
    return el.scrollHeight - el.scrollTop - el.clientHeight < AT_BOTTOM_THRESHOLD;
}

export const MessageList = forwardRef<MessageListHandle, MessageListProps>(function MessageList({
    messages,
    currentUserId,
    sessionKey,
    initialUnreadCount,
    onReact,
    onRemoveReaction,
    onReply,
    onOpenTimed,
    onLoadOlder,
    onMediaLoadError,
    onRetryFailed,
    onDeleteFailed,
    onDeleteForEveryone,
    onAtBottomChange,
    onJumpToBottom,
    searchQuery = '',
    activeSearchMessageId = null,
    searchHitIds,
}, ref) {
    const listRef = useRef<HTMLDivElement | null>(null);
    const rowRefs = useRef(new Map<number, HTMLDivElement>());
    const [actionTarget, setActionTarget] = useState<{ message: ChatMessage; anchor: DOMRect } | null>(null);
    const [failedMessage, setFailedMessage] = useState<ChatMessage | null>(null);
    const [atBottom, setAtBottom] = useState(true);
    const atBottomRef = useRef(true);
    const prevLenRef = useRef(0);
    const prevFirstIdRef = useRef<number | null>(null);
    const prevLastKeyRef = useRef<string | null>(null);
    const initialScrollDoneRef = useRef<number | null>(null);
    const canLoadOlderRef = useRef(false);
    const pendingPrependScrollRef = useRef<number | null>(null);
    const [listReady, setListReady] = useState(false);

    const firstUnreadMessageId = useMemo(
        () => findFirstUnreadMessageId(messages, initialUnreadCount, currentUserId),
        [messages, initialUnreadCount, currentUserId],
    );

    useRegisterBackLayer(actionTarget !== null, () => setActionTarget(null));
    useRegisterBackLayer(failedMessage !== null, () => setFailedMessage(null));

    const scrollToBottom = useCallback((behavior: ScrollBehavior = 'smooth') => {
        const el = listRef.current;
        if (!el) {
            return;
        }
        el.scrollTo({ top: el.scrollHeight, behavior });
    }, []);

    const scrollToMessage = useCallback((messageId: number, behavior: ScrollBehavior = 'smooth') => {
        const row = rowRefs.current.get(messageId);
        if (!row) {
            return;
        }
        row.scrollIntoView({ behavior, block: 'center' });
    }, []);

    const updateAtBottom = useCallback((next: boolean) => {
        atBottomRef.current = next;
        setAtBottom((prev) => (prev === next ? prev : next));
        onAtBottomChange?.(next);
    }, [onAtBottomChange]);

    const syncAtBottomFromScroll = useCallback(() => {
        const el = listRef.current;
        if (!el) {
            return;
        }
        updateAtBottom(isNearBottom(el));
    }, [updateAtBottom]);

    useImperativeHandle(ref, () => ({
        scrollToBottom,
        scrollToMessage,
    }), [scrollToBottom, scrollToMessage]);

    // Reset per-session scroll state.
    useEffect(() => {
        initialScrollDoneRef.current = null;
        canLoadOlderRef.current = false;
        setListReady(false);
        prevLenRef.current = 0;
        prevFirstIdRef.current = null;
        prevLastKeyRef.current = null;
        pendingPrependScrollRef.current = null;
        updateAtBottom(true);
    }, [sessionKey, updateAtBottom]);

    // Initial scroll once messages are available for this session.
    useEffect(() => {
        if (initialScrollDoneRef.current === sessionKey) {
            return;
        }

        if (messages.length === 0) {
            canLoadOlderRef.current = false;
            setListReady(true);
            return;
        }

        const runInitialScroll = () => {
            scrollToBottom('auto');
            syncAtBottomFromScroll();
        };

        runInitialScroll();
        const raf = requestAnimationFrame(runInitialScroll);
        const t1 = window.setTimeout(runInitialScroll, 50);
        const t2 = window.setTimeout(() => {
            runInitialScroll();
            // Enable history fetch only after we've landed near the newest messages.
            canLoadOlderRef.current = true;
            setListReady(true);
        }, 200);

        initialScrollDoneRef.current = sessionKey;

        return () => {
            cancelAnimationFrame(raf);
            window.clearTimeout(t1);
            window.clearTimeout(t2);
        };
    }, [
        messages.length,
        sessionKey,
        scrollToBottom,
        syncAtBottomFromScroll,
    ]);

    // Keep anchor/bottom stable while media changes layout.
    useEffect(() => {
        const el = listRef.current;
        if (!el || typeof ResizeObserver === 'undefined') {
            return undefined;
        }

        let raf = 0;
        const observer = new ResizeObserver(() => {
            cancelAnimationFrame(raf);
            raf = requestAnimationFrame(() => {
                if (initialScrollDoneRef.current !== sessionKey) {
                    return;
                }
                if (atBottomRef.current) {
                    scrollToBottom('auto');
                }
            });
        });

        observer.observe(el);
        return () => {
            cancelAnimationFrame(raf);
            observer.disconnect();
        };
    }, [sessionKey, scrollToBottom]);

    // Preserve scroll position when older messages are prepended.
    useEffect(() => {
        const el = listRef.current;
        if (!el || messages.length === 0) {
            prevFirstIdRef.current = messages[0]?.id ?? null;
            return;
        }

        const firstId = messages.find((m) => m.id != null && m.id > 0)?.id ?? null;
        const prevFirstId = prevFirstIdRef.current;
        prevFirstIdRef.current = firstId;

        if (
            pendingPrependScrollRef.current != null &&
            prevFirstId != null &&
            firstId != null &&
            firstId < prevFirstId
        ) {
            const delta = el.scrollHeight - pendingPrependScrollRef.current;
            if (delta > 0) {
                el.scrollTop += delta;
            }
            pendingPrependScrollRef.current = null;
        }
    }, [messages]);

    // Auto-scroll on new messages; always follow own sends.
    useEffect(() => {
        const el = listRef.current;
        if (!el) {
            return;
        }

        const grew = messages.length > prevLenRef.current;
        prevLenRef.current = messages.length;

        if (!grew) {
            return;
        }

        const last = messages[messages.length - 1];
        const lastKey = last
            ? last.id != null && last.id > 0
                ? `id:${last.id}`
                : `local:${last.client_message_id ?? last.created_at}`
            : null;
        const isNewTail = lastKey != null && lastKey !== prevLastKeyRef.current;
        prevLastKeyRef.current = lastKey;

        if (!isNewTail) {
            return;
        }

        const isOwnSend = last != null && Boolean(last._local);

        if (isOwnSend || atBottomRef.current) {
            scrollToBottom('auto');
        }
    }, [messages, currentUserId, scrollToBottom]);

    const onScroll = () => {
        const el = listRef.current;
        if (!el) {
            return;
        }
        updateAtBottom(isNearBottom(el));
        if (!canLoadOlderRef.current) {
            return;
        }
        if (el.scrollTop < LOAD_OLDER_THRESHOLD) {
            pendingPrependScrollRef.current = el.scrollHeight;
            onLoadOlder();
        }
    };

    let lastDay = '';

    return (
        <>
            <div
                className={listReady ? 'chat-list chat-list--ready' : 'chat-list'}
                ref={listRef}
                onScroll={onScroll}
            >
                {messages.map((message) => {
                    const isMine = currentUserId != null && message.sender_id === currentUserId;
                    const key = dayKey(message.created_at);
                    const showDay = key !== lastDay && message.content_type !== 'System';
                    const showUnreadSep =
                        firstUnreadMessageId != null &&
                        message.id === firstUnreadMessageId &&
                        initialUnreadCount > 0;
                    lastDay = key;
                    const messageId = message.id != null && message.id > 0 ? message.id : null;
                    const isSearchHit = messageId != null && Boolean(searchHitIds?.has(messageId));
                    const isSearchActive = messageId != null && messageId === activeSearchMessageId;
                    const rowClass = [
                        'chat-msg',
                        isSearchHit ? 'is-search-hit' : '',
                        isSearchActive ? 'is-search-active' : '',
                    ]
                        .filter(Boolean)
                        .join(' ');
                    return (
                        <div
                            className={rowClass}
                            key={
                                message.id != null && message.id > 0
                                    ? `m${message.id}`
                                    : (message.client_message_id ?? `t${message.created_at}`)
                            }
                            ref={(el) => {
                                if (el && message.id != null && message.id > 0) {
                                    rowRefs.current.set(message.id, el);
                                }
                            }}
                        >
                            {showUnreadSep ? (
                                <div className="chat-unread-sep" data-unread-anchor>
                                    پیام‌های خوانده‌نشده
                                </div>
                            ) : null}
                            {showDay ? <div className="chat-date-sep">{formatDay(message.created_at)}</div> : null}
                            <MessageBubble
                                message={message}
                                isMine={isMine}
                                onOpenActions={(m, anchor) => setActionTarget({ message: m, anchor })}
                                onFailedPress={(m) => setFailedMessage(m)}
                                onRemoveReaction={onRemoveReaction}
                                onReply={onReply}
                                onReplyClick={(replyToId) => scrollToMessage(replyToId)}
                                onOpenTimed={onOpenTimed}
                                onMediaLoadError={onMediaLoadError}
                                searchQuery={isSearchHit ? searchQuery : ''}
                            />
                        </div>
                    );
                })}

            </div>

            {failedMessage ? (
                <div className="chat-action-sheet" onClick={() => setFailedMessage(null)}>
                    <div className="chat-action-sheet__panel" onClick={(e) => e.stopPropagation()}>
                        <p className="chat-action-sheet__title">پیام ارسال نشد</p>
                        <p className="chat-action-sheet__subtitle">می‌خواهید دوباره ارسال شود یا حذف گردد؟</p>
                        <button
                            type="button"
                            className="chat-action-sheet__item"
                            onClick={() => {
                                onRetryFailed?.(failedMessage);
                                setFailedMessage(null);
                            }}
                        >
                            <IconRetry className="chat-action-sheet__item-icon" width={20} height={20} />
                            <span>ارسال مجدد</span>
                        </button>
                        <button
                            type="button"
                            className="chat-action-sheet__item is-danger"
                            onClick={() => {
                                onDeleteFailed?.(failedMessage);
                                setFailedMessage(null);
                            }}
                        >
                            <IconTrash className="chat-action-sheet__item-icon" width={20} height={20} />
                            <span>حذف پیام</span>
                        </button>
                        <button type="button" className="chat-action-sheet__item" onClick={() => setFailedMessage(null)}>
                            <IconClose className="chat-action-sheet__item-icon" width={20} height={20} />
                            <span>انصراف</span>
                        </button>
                    </div>
                </div>
            ) : null}

            {actionTarget ? (
                <MessageActionMenu
                    message={actionTarget.message}
                    isMine={currentUserId != null && actionTarget.message.sender_id === currentUserId}
                    anchor={actionTarget.anchor}
                    canDelete={
                        currentUserId != null
                        && actionTarget.message.sender_id === currentUserId
                        && actionTarget.message.content_type !== 'System'
                        && Boolean(onDeleteForEveryone)
                    }
                    onReact={(emoji) => {
                        onReact(actionTarget.message, emoji);
                        setActionTarget(null);
                    }}
                    onReply={() => {
                        onReply(actionTarget.message);
                        setActionTarget(null);
                    }}
                    onCopy={() => {
                        void navigator.clipboard?.writeText(actionTarget.message.body ?? '');
                        setActionTarget(null);
                    }}
                    onDelete={() => {
                        onDeleteForEveryone?.(actionTarget.message);
                        setActionTarget(null);
                    }}
                    onClose={() => setActionTarget(null)}
                />
            ) : null}

            {!atBottom ? (
                <button
                    type="button"
                    className="chat-scroll-down"
                    aria-label="رفتن به آخرین پیام"
                    onClick={() => {
                        if (onJumpToBottom) {
                            onJumpToBottom();
                        } else {
                            scrollToBottom('smooth');
                            syncAtBottomFromScroll();
                        }
                    }}
                >
                    <IconChevronDown width={22} height={22} />
                    {initialUnreadCount > 0 ? (
                        <span className="chat-scroll-down__badge">
                            {initialUnreadCount > 99 ? '99+' : initialUnreadCount}
                        </span>
                    ) : null}
                </button>
            ) : null}
        </>
    );
});
