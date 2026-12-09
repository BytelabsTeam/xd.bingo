import { useLayoutEffect, useRef, useState, type CSSProperties } from 'react';
import { IconCopy, IconTrash } from '@/components/ui/AppIcon';
import { renderTwemojiText } from '../lib/twemoji';
import { REACTION_EMOJIS, type ChatMessage } from '../types';

interface MessageActionMenuProps {
    message: ChatMessage;
    isMine: boolean;
    anchor: DOMRect;
    canDelete: boolean;
    onReact: (emoji: string) => void;
    onReply: () => void;
    onCopy: () => void;
    onDelete: () => void;
    onClose: () => void;
}

function ReplyIcon(props: { width?: number; height?: number; className?: string }) {
    return (
        <svg
            viewBox="0 0 24 24"
            width={props.width ?? 20}
            height={props.height ?? 20}
            fill="none"
            stroke="currentColor"
            strokeWidth="1.85"
            strokeLinecap="round"
            strokeLinejoin="round"
            className={props.className}
            aria-hidden="true"
        >
            <path d="M9 14L4 9l5-5" />
            <path d="M20 20v-7a4 4 0 0 0-4-4H4" />
        </svg>
    );
}

export function MessageActionMenu({
    message,
    isMine,
    anchor,
    canDelete,
    onReact,
    onReply,
    onCopy,
    onDelete,
    onClose,
}: MessageActionMenuProps) {
    const panelRef = useRef<HTMLDivElement>(null);
    const [style, setStyle] = useState<CSSProperties>({
        position: 'fixed',
        top: 0,
        left: 0,
        visibility: 'hidden',
    });

    const canReact = message.content_type !== 'System'
        && message.id != null
        && message.id > 0;
    const canCopy = Boolean(message.body?.trim());
    const canReply = message.content_type !== 'System'
        && (Boolean(message.id && message.id > 0) || Boolean(message.client_message_id));

    useLayoutEffect(() => {
        const panel = panelRef.current;
        if (!panel) {
            return;
        }

        const pad = 12;
        const gap = 10;
        const vw = window.innerWidth;
        const vh = window.innerHeight;
        const rect = panel.getBoundingClientRect();
        const preferAbove = anchor.top > rect.height + gap + pad;
        let top = preferAbove ? anchor.top - gap - rect.height : anchor.bottom + gap;
        top = Math.max(pad, Math.min(top, vh - rect.height - pad));

        let left = isMine ? anchor.right - rect.width : anchor.left;
        left = Math.max(pad, Math.min(left, vw - rect.width - pad));

        setStyle({
            position: 'fixed',
            top,
            left,
            visibility: 'visible',
        });
    }, [anchor, isMine, message.id]);

    return (
        <div className="chat-msg-menu" role="presentation" onClick={onClose}>
            <div
                ref={panelRef}
                className={`chat-msg-menu__panel${isMine ? ' is-mine' : ' is-theirs'}`}
                style={style}
                role="dialog"
                aria-label="گزینه‌های پیام"
                onClick={(e) => e.stopPropagation()}
            >
                {canReact ? (
                    <div className="chat-msg-menu__reactions" aria-label="ری‌اکشن">
                        {REACTION_EMOJIS.map((emoji) => (
                            <button
                                key={emoji}
                                type="button"
                                className="chat-msg-menu__emoji"
                                onClick={() => onReact(emoji)}
                                aria-label={emoji}
                            >
                                {renderTwemojiText(emoji)}
                            </button>
                        ))}
                    </div>
                ) : null}

                <div className="chat-msg-menu__actions">
                    {canReply ? (
                        <button type="button" className="chat-msg-menu__item" onClick={onReply}>
                            <ReplyIcon className="chat-msg-menu__item-icon" />
                            <span>پاسخ</span>
                        </button>
                    ) : null}
                    {canCopy ? (
                        <button type="button" className="chat-msg-menu__item" onClick={onCopy}>
                            <IconCopy className="chat-msg-menu__item-icon" width={20} height={20} />
                            <span>کپی</span>
                        </button>
                    ) : null}
                    {canDelete ? (
                        <button type="button" className="chat-msg-menu__item is-danger" onClick={onDelete}>
                            <IconTrash className="chat-msg-menu__item-icon" width={20} height={20} />
                            <span>حذف</span>
                        </button>
                    ) : null}
                </div>
            </div>
        </div>
    );
}
