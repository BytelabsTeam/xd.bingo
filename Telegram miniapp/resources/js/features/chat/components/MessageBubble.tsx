import { memo, useEffect, useRef, useState } from 'react';
import { IconAlertCircle } from '@/components/ui/AppIcon';
import { formatTime } from '../lib/format';
import { highlightSearchText } from '../lib/messageSearch';
import { renderTwemojiText } from '../lib/twemoji';
import type { ChatMessage } from '../types';
import { MediaContent } from './MediaContent';

interface MessageBubbleProps {
    message: ChatMessage;
    isMine: boolean;
    onOpenActions: (message: ChatMessage, anchor: DOMRect) => void;
    onFailedPress?: (message: ChatMessage) => void;
    onRemoveReaction?: (message: ChatMessage) => void;
    onReply: (message: ChatMessage) => void;
    onReplyClick: (replyToId: number) => void;
    onOpenTimed: (message: ChatMessage) => void;
    onMediaLoadError?: (message: ChatMessage) => void;
    searchQuery?: string;
}


// Telegram-style swipe-to-reply tuning: how far a leftward drag can travel and
// the distance past which releasing fires the reply.
const SWIPE_MAX = 84;
const SWIPE_TRIGGER = 56;

function ReplyArrowIcon() {
    return (
        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
            <polyline points="9 14 4 9 9 4" />
            <path d="M20 20v-5a4 4 0 0 0-4-4H4" />
        </svg>
    );
}

/** Single check = sent; double check = read. Shared with inbox preview. */
export function ChatTicks({ read, className = '' }: { read: boolean; className?: string }) {
    const stroke = {
        fill: 'none' as const,
        stroke: 'currentColor',
        strokeWidth: 0.5,
        strokeLinecap: 'round' as const,
        strokeLinejoin: 'round' as const,
    };
    return (
        <span className={`chat-ticks${read ? ' is-read' : ''}${className ? ` ${className}` : ''}`} aria-hidden="true">
            {read ? (
                <svg width="10" height="10" viewBox="0 0 10 10">
                    <path d="M7.49992 2.5L2.91659 7.08333L0.833252 5" {...stroke} />
                    <path d="M9.16675 4.16675L6.04175 7.29175L5.41675 6.66675" {...stroke} />
                </svg>
            ) : (
                <svg width="10" height="10" viewBox="0 0 10 10">
                    <path d="M7.49992 2.5L2.91659 7.08333L0.833252 5" {...stroke} />
                </svg>
            )}
        </span>
    );
}

function MessageBubbleImpl({ message, isMine, onOpenActions, onFailedPress, onRemoveReaction, onReply, onReplyClick, onOpenTimed, onMediaLoadError, searchQuery = '' }: MessageBubbleProps) {
    // Hooks must run before the System early-return; a System row is inert anyway.
    const [dragX, setDragX] = useState(0);
    const [swiping, setSwiping] = useState(false);
    const rowRef = useRef<HTMLDivElement | null>(null);
    const bubbleRef = useRef<HTMLDivElement | null>(null);
    const ignoreClickRef = useRef(false);
    const swipe = useRef<{
        startX: number;
        startY: number;
        mode: 'idle' | 'horizontal' | 'vertical';
        dx: number;
        onInteractive: boolean;
    }>({
        startX: 0,
        startY: 0,
        mode: 'idle',
        dx: 0,
        onInteractive: false,
    });

    // Keep latest props/state in refs so native listeners stay stable.
    const messageRef = useRef(message);
    const isMineRef = useRef(isMine);
    const onReplyRef = useRef(onReply);
    const onOpenActionsRef = useRef(onOpenActions);
    const onFailedPressRef = useRef(onFailedPress);
    messageRef.current = message;
    isMineRef.current = isMine;
    onReplyRef.current = onReply;
    onOpenActionsRef.current = onOpenActions;
    onFailedPressRef.current = onFailedPress;

    const canReply =
        message.content_type !== 'System' &&
        (Boolean(message.id && message.id > 0) || Boolean(message.client_message_id));
    const canReplyRef = useRef(canReply);
    canReplyRef.current = canReply;

    const isInteractiveSwipeTarget = (target: EventTarget | null): boolean => {
        if (!(target instanceof Element)) {
            return false;
        }
        return Boolean(
            target.closest('.chat-reaction-pill')
            || target.closest('.chat-bubble__reply')
            || target.closest('button, a, input, textarea, select, video'),
        );
    };

    // Capture-phase native listeners on the full row so swipe-to-reply works from
    // the empty gutter beside the bubble, not only when the touch starts on the bubble.
    useEffect(() => {
        if (message.content_type === 'System') {
            return;
        }
        const row = rowRef.current;
        if (!row) {
            return;
        }

        const onStart = (e: TouchEvent) => {
            const t = e.touches[0];
            if (!t) {
                return;
            }
            if (isInteractiveSwipeTarget(e.target)) {
                return;
            }
            const bubble = bubbleRef.current;
            const onInteractive = Boolean(
                bubble && e.target instanceof Node && bubble.contains(e.target),
            );
            swipe.current = {
                startX: t.clientX,
                startY: t.clientY,
                mode: 'idle',
                dx: 0,
                onInteractive,
            };
        };

        const onMove = (e: TouchEvent) => {
            const t = e.touches[0];
            if (!t) {
                return;
            }
            const dx = t.clientX - swipe.current.startX;
            const dy = t.clientY - swipe.current.startY;

            if (swipe.current.mode === 'idle' && (Math.abs(dx) > 10 || Math.abs(dy) > 10)) {
                swipe.current.mode = Math.abs(dx) > Math.abs(dy) ? 'horizontal' : 'vertical';
                if (swipe.current.mode === 'horizontal') {
                    setSwiping(true);
                }
            }

            if (swipe.current.mode === 'horizontal' && canReplyRef.current) {
                // Claim the gesture so the list does not scroll while replying.
                e.preventDefault();
                const clamped = Math.max(-SWIPE_MAX, Math.min(0, dx));
                swipe.current.dx = clamped;
                setDragX(clamped);
            }
        };

        const onEnd = () => {
            const dx = swipe.current.dx;
            const modeAtEnd = swipe.current.mode;
            const wasHorizontal = modeAtEnd === 'horizontal';
            const startedOnInteractive = swipe.current.onInteractive;
            const msg = messageRef.current;
            const isFailed = msg._sendState === 'failed';
            const fired = wasHorizontal && dx <= -SWIPE_TRIGGER && canReplyRef.current;
            const wasTap = startedOnInteractive && modeAtEnd === 'idle';
            swipe.current.mode = 'idle';
            swipe.current.dx = 0;
            swipe.current.onInteractive = false;
            setSwiping(false);
            setDragX(0);

            // Suppress the synthetic click that follows touchend.
            ignoreClickRef.current = true;
            window.setTimeout(() => {
                ignoreClickRef.current = false;
            }, 450);

            if (fired) {
                onReplyRef.current(msg);
                return;
            }
            if (isFailed && isMineRef.current && wasTap) {
                onFailedPressRef.current?.(msg);
                return;
            }
            if (!isFailed && wasTap) {
                const bubble = bubbleRef.current;
                if (bubble) {
                    onOpenActionsRef.current(msg, bubble.getBoundingClientRect());
                }
            }
        };

        const capture = true;
        row.addEventListener('touchstart', onStart, { passive: true, capture });
        row.addEventListener('touchmove', onMove, { passive: false, capture });
        row.addEventListener('touchend', onEnd, { passive: true, capture });
        row.addEventListener('touchcancel', onEnd, { passive: true, capture });
        return () => {
            row.removeEventListener('touchstart', onStart, capture);
            row.removeEventListener('touchmove', onMove, capture);
            row.removeEventListener('touchend', onEnd, capture);
            row.removeEventListener('touchcancel', onEnd, capture);
        };
    }, [message.content_type]);

    if (message.content_type === 'System') {
        const systemBody =
            message.metadata?.body_fa
            || message.body
            || (message.system_event === 'MatchedViaLike' ? 'شما با هم مچ شدید!' : null)
            || (message.system_event === 'DirectChatAccepted'
                ? 'الان می‌تونید با هم چت کنید.'
                : null)
            || (message.system_event === 'Unmatched' ? 'آن‌مچ شدید — دیگر نمی‌توانید پیام بدهید.' : null)
            || (message.system_event === 'Blocked' ? 'مسدود شدید — دیگر نمی‌توانید پیام بدهید.' : null)
            || message.system_event
            || '';
        // Like-match heart only — DirectChatAccepted uses the same template text but no heart.
        const isMatch = message.system_event === 'MatchedViaLike';
        return (
            <div className={`chat-system-line${isMatch ? ' chat-system-line--match' : ''}`}>
                {systemBody}
            </div>
        );
    }

    const isFailed = message._sendState === 'failed';
    const swipeProgress = Math.min(1, Math.abs(dragX) / SWIPE_TRIGGER);

    // Photo/video bubbles use the edge-to-edge media frame whether they're the
    // downloaded media OR the tap-to-download placeholder, so the frame is stable
    // across the download (no media_url gate here — incoming media is fetched on
    // demand and its URL lives in the download store, not on the message).
    const isVisualMedia =
        message.content_type === 'Media' &&
        (message.media_kind === 'Image' || message.media_kind === 'Video') &&
        (!message.media_view_mode || message.media_view_mode === 'Normal');
    const hasCaption = Boolean(message.body);
    const overlayMeta = isVisualMedia && !hasCaption;

    const meta = (
        <span className={`chat-bubble__meta${overlayMeta ? ' chat-bubble__meta--overlay' : ''}`}>
            {message.is_edited ? (
                <span className="chat-bubble__edited">ویرایش‌شده</span>
            ) : null}
            {message._sendState === 'pending' ? (
                <span className="chat-bubble__pending" aria-label="در حال ارسال" role="status" />
            ) : (
                formatTime(message.created_at)
            )}
            {isMine && message._sendState !== 'pending' && !isFailed ? (
                <ChatTicks read={message.read_state === 'read'} />
            ) : null}
            {isFailed ? (
                <IconAlertCircle className="chat-bubble__failed-icon" width={11} height={11} aria-hidden="true" />
            ) : null}
        </span>
    );

    const bubbleClass = [
        'chat-bubble',
        isVisualMedia ? 'chat-bubble--media' : '',
        isVisualMedia && hasCaption ? 'has-caption' : '',
        isFailed ? 'is-failed' : '',
    ]
        .filter(Boolean)
        .join(' ');

    return (
        <div
            ref={rowRef}
            className={`chat-row ${isMine ? 'is-mine' : 'is-theirs'}${swiping ? ' is-swiping' : ''}`}
        >
            {/* Forces a full-width hit target; WebView often ignores empty flex gutters. */}
            <div className="chat-row__hit" aria-hidden="true" />
            {canReply ? (
                <span
                    className="chat-swipe-reply"
                    aria-hidden="true"
                    style={{ opacity: swipeProgress, transform: `scale(${0.6 + swipeProgress * 0.4})` }}
                >
                    <ReplyArrowIcon />
                </span>
            ) : null}
            <div
                className="chat-row__slide"
                style={{
                    transform: dragX ? `translateX(${dragX}px)` : undefined,
                    transition: swiping ? 'none' : 'transform 0.2s ease',
                }}
            >
                <div
                    ref={bubbleRef}
                    className={bubbleClass}
                    role="button"
                    tabIndex={0}
                    aria-label={isFailed && isMine ? 'پیام ارسال نشده — برای گزینه‌ها لمس کنید' : 'گزینه‌های پیام'}
                    onClick={(e) => {
                        if (ignoreClickRef.current) {
                            return;
                        }
                        if (isFailed && isMine) {
                            onFailedPress?.(message);
                            return;
                        }
                        onOpenActions(message, (e.currentTarget as HTMLElement).getBoundingClientRect());
                    }}
                    onKeyDown={(e) => {
                        if (e.key !== 'Enter' && e.key !== ' ') {
                            return;
                        }
                        e.preventDefault();
                        if (isFailed && isMine) {
                            onFailedPress?.(message);
                            return;
                        }
                        onOpenActions(message, (e.currentTarget as HTMLElement).getBoundingClientRect());
                    }}
                    onContextMenu={(e) => {
                        e.preventDefault();
                        if (isFailed && isMine) {
                            onFailedPress?.(message);
                            return;
                        }
                        onOpenActions(message, (e.currentTarget as HTMLElement).getBoundingClientRect());
                    }}
                >
                {message.reply_to ? (
                    <div
                        className="chat-bubble__reply"
                        onClick={() => message.reply_to && onReplyClick(message.reply_to.id)}
                    >
                        <span className="chat-bubble__reply-author">پاسخ</span>
                        <span>
                            {message.reply_to.content_type === 'Text'
                                ? renderTwemojiText(message.reply_to.body)
                                : `رسانه ${message.reply_to.media_kind ?? ''}`.trim()}
                        </span>
                    </div>
                ) : null}

                {message.content_type === 'Media' ? (
                    <div className="chat-bubble__media-wrap">
                        <MediaContent message={message} isMine={isMine} onOpenTimed={onOpenTimed} onMediaLoadError={onMediaLoadError} />
                        {overlayMeta ? meta : null}
                    </div>
                ) : null}

                {hasCaption ? (
                    <div className="chat-bubble__text">
                        {searchQuery.trim()
                            ? highlightSearchText(String(message.body ?? ''), searchQuery)
                            : renderTwemojiText(message.body)}
                    </div>
                ) : null}

                {message.reactions && message.reactions.length > 0 ? (
                    <div className="chat-reactions">
                        {message.reactions.map((r) => {
                            const mine = Boolean(r.reacted);
                            const label = `${r.emoji}${r.count > 1 ? ` ${r.count}` : ''}`;
                            if (mine && onRemoveReaction) {
                                return (
                                    <button
                                        key={r.emoji}
                                        type="button"
                                        className="chat-reaction-pill is-mine"
                                        onClick={(e) => {
                                            e.stopPropagation();
                                            onRemoveReaction(message);
                                        }}
                                        onTouchStart={(e) => e.stopPropagation()}
                                        onMouseDown={(e) => e.stopPropagation()}
                                    >
                                        {label}
                                    </button>
                                );
                            }
                            return (
                                <span key={r.emoji} className={`chat-reaction-pill${mine ? ' is-mine' : ''}`}>
                                    {label}
                                </span>
                            );
                        })}
                    </div>
                ) : null}

                {!overlayMeta ? meta : null}
                </div>
            </div>
        </div>
    );
}

export const MessageBubble = memo(MessageBubbleImpl);
