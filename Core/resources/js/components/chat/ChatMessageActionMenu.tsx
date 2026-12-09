import { useCallback, useEffect, useLayoutEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { CornerDownRight, Pencil, Trash2 } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { CHAT_REACTION_EMOJIS, type ChatReactionEmoji } from '@/lib/chat-reactions';
import { messageHasOwnReaction } from '@/lib/chat-reaction-burst';
import { canEditChatMessage } from '@/lib/chat-edit';
import { cn } from '@/lib/utils';
import type { ChatBubbleMessage } from '@/components/chat/ChatBubble';
import { ChatMessageActionPreview } from '@/components/chat/ChatMessageActionPreview';

export type MessageActionAnchor = {
    message: ChatBubbleMessage;
    rect: DOMRect;
    locale: string;
    isFirstInGroup: boolean;
    isLastInGroup: boolean;
};

interface ChatMessageActionMenuProps {
    anchor: MessageActionAnchor | null;
    onClose: () => void;
    onReply: (message: ChatBubbleMessage) => void;
    onReactionPick: (message: ChatBubbleMessage, emoji: ChatReactionEmoji) => void;
    onEdit?: (message: ChatBubbleMessage) => void;
    onDelete?: (message: ChatBubbleMessage) => void;
}

const MENU_WIDTH = 300;
const VIEWPORT_PAD = 12;

function clamp(value: number, min: number, max: number): number {
    return Math.min(max, Math.max(min, value));
}

export function ChatMessageActionMenu({
    anchor,
    onClose,
    onReply,
    onReactionPick,
    onEdit,
    onDelete,
}: ChatMessageActionMenuProps) {
    const { t } = useTranslation();
    const [visible, setVisible] = useState(false);
    const [exiting, setExiting] = useState(false);
    const [layout, setLayout] = useState<{
        menuLeft: number;
        menuTop: number;
        placeAbove: boolean;
        cloneLeft: number;
        cloneTop: number;
    } | null>(null);
    const menuRef = useRef<HTMLDivElement>(null);

    const requestClose = useCallback(() => {
        setExiting(true);
        setVisible(false);
        window.setTimeout(() => {
            setExiting(false);
            onClose();
        }, 220);
    }, [onClose]);

    useLayoutEffect(() => {
        if (!anchor) {
            setVisible(false);
            setLayout(null);
            return;
        }

        const { rect } = anchor;
        const menuHeight = menuRef.current?.offsetHeight ?? 132;
        const spaceAbove = rect.top - VIEWPORT_PAD;
        const spaceBelow = window.innerHeight - rect.bottom - VIEWPORT_PAD;
        const placeAbove = spaceAbove >= menuHeight + 16 || spaceAbove >= spaceBelow;

        const menuLeft = clamp(
            rect.left + rect.width / 2 - MENU_WIDTH / 2,
            VIEWPORT_PAD,
            window.innerWidth - MENU_WIDTH - VIEWPORT_PAD,
        );

        const menuTop = placeAbove
            ? rect.top - menuHeight - 10
            : rect.bottom + 10;

        setLayout({
            menuLeft,
            menuTop: clamp(menuTop, VIEWPORT_PAD, window.innerHeight - menuHeight - VIEWPORT_PAD),
            placeAbove,
            cloneLeft: rect.left,
            cloneTop: rect.top,
        });
        setVisible(true);
    }, [anchor]);

    useEffect(() => {
        if (!anchor) {
            return;
        }

        const onKey = (e: KeyboardEvent) => {
            if (e.key === 'Escape') {
                requestClose();
            }
        };

        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, [anchor, requestClose]);

    if (!anchor || !layout) {
        return null;
    }

    const { message, locale, isFirstInGroup, isLastInGroup } = anchor;

    const content = (
        <>
            <button
                type="button"
                aria-label={t('common.close')}
                className={cn(
                    'fixed inset-0 z-[200] cursor-default bg-black/30 backdrop-blur-[2px] transition-opacity duration-200',
                    visible && !exiting ? 'opacity-100' : 'opacity-0',
                )}
                onClick={requestClose}
            />

            <div
                className={cn(
                    'pointer-events-none fixed z-[201] max-w-[min(82vw,320px)] transition-all duration-200 ease-out',
                    visible && !exiting ? 'chat-message-clone-in' : 'chat-message-clone-out opacity-0',
                )}
                style={{
                    left: layout.cloneLeft,
                    top: layout.cloneTop,
                    width: anchor.rect.width,
                }}
            >
                <ChatMessageActionPreview
                    message={message}
                    locale={locale}
                    isFirstInGroup={isFirstInGroup}
                    isLastInGroup={isLastInGroup}
                />
            </div>

            <div
                ref={menuRef}
                role="menu"
                aria-label={t('chat.actions.menu')}
                className={cn(
                    'fixed z-[202] flex w-[300px] flex-col gap-2 transition-all duration-220 ease-[cubic-bezier(0.34,1.2,0.64,1)]',
                    layout.placeAbove ? 'origin-bottom' : 'origin-top',
                    visible && !exiting ? 'chat-action-menu-in' : 'chat-action-menu-out pointer-events-none',
                )}
                style={{ left: layout.menuLeft, top: layout.menuTop }}
            >
                <div
                    role="group"
                    aria-label={t('chat.reactions.pick')}
                    className="flex items-center justify-between gap-0.5 rounded-2xl border border-white/10 bg-[oklch(22%_0.02_264/0.92)] px-1.5 py-1.5 shadow-2xl backdrop-blur-xl"
                >
                    {CHAT_REACTION_EMOJIS.map((emoji, index) => (
                        <button
                            key={emoji}
                            type="button"
                            role="menuitem"
                            className={cn(
                                'chat-action-emoji-btn flex h-10 w-10 items-center justify-center rounded-xl text-[1.65rem] leading-none transition-transform hover:bg-white/10 active:scale-90',
                                messageHasOwnReaction(message.reactions, emoji) &&
                                    'bg-white/15 ring-1 ring-white/25',
                            )}
                            style={{ animationDelay: `${index * 35}ms` }}
                            onClick={() => {
                                requestClose();
                                onReactionPick(message, emoji);
                            }}
                        >
                            {emoji}
                        </button>
                    ))}
                </div>

                <button
                    type="button"
                    role="menuitem"
                    className="chat-action-reply-btn flex w-full items-center gap-3 rounded-2xl border border-white/10 bg-[oklch(22%_0.02_264/0.92)] px-4 py-3 text-start text-[15px] font-medium text-white shadow-2xl backdrop-blur-xl transition-colors hover:bg-white/10 active:scale-[0.98]"
                    onClick={() => {
                        onReply(message);
                        requestClose();
                    }}
                >
                    <span className="flex h-9 w-9 items-center justify-center rounded-full bg-white/10">
                        <CornerDownRight className="h-5 w-5 rtl:rotate-180" />
                    </span>
                    {t('chat.actions.reply')}
                </button>

                {onEdit && canEditChatMessage(message) && (
                    <button
                        type="button"
                        role="menuitem"
                        className="chat-action-reply-btn flex w-full items-center gap-3 rounded-2xl border border-white/10 bg-[oklch(22%_0.02_264/0.92)] px-4 py-3 text-start text-[15px] font-medium text-white shadow-2xl backdrop-blur-xl transition-colors hover:bg-white/10 active:scale-[0.98]"
                        onClick={() => {
                            onEdit(message);
                            requestClose();
                        }}
                    >
                        <span className="flex h-9 w-9 items-center justify-center rounded-full bg-white/10">
                            <Pencil className="h-5 w-5" />
                        </span>
                        {t('chat.actions.edit')}
                    </button>
                )}

                {onDelete &&
                    message.isOwn &&
                    message.content_type !== 'System' &&
                    !message.typing && (
                        <button
                            type="button"
                            role="menuitem"
                            className="chat-action-reply-btn flex w-full items-center gap-3 rounded-2xl border border-white/10 bg-[oklch(22%_0.02_264/0.92)] px-4 py-3 text-start text-[15px] font-medium text-red-300 shadow-2xl backdrop-blur-xl transition-colors hover:bg-white/10 active:scale-[0.98]"
                            onClick={() => {
                                onDelete(message);
                                requestClose();
                            }}
                        >
                            <span className="flex h-9 w-9 items-center justify-center rounded-full bg-red-500/15">
                                <Trash2 className="h-5 w-5" />
                            </span>
                            {t('chat.actions.delete')}
                        </button>
                    )}
            </div>
        </>
    );

    return createPortal(content, document.body);
}
