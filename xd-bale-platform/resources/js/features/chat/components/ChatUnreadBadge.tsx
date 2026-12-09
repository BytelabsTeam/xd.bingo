import { useEffect } from 'react';
import { useChatStore } from '@/features/chat/state/chatStore';

function selectInboxUnreadTotal(inbox: { unread_count?: number }[]): number {
    return inbox.reduce((sum, row) => sum + (row.unread_count ?? 0), 0);
}

export function ChatUnreadBadge({ className = '', size = 'sm' }: { className?: string; size?: 'sm' | 'md' }) {
    const unreadTotal = useChatStore((s) => selectInboxUnreadTotal(s.inbox));

    useEffect(() => {
        useChatStore.getState().hydrateInbox();
    }, []);

    if (unreadTotal <= 0) {
        return null;
    }

    const label = unreadTotal > 99 ? '۹۹+' : unreadTotal.toLocaleString('fa-IR');

    return (
        <span
            className={`chat-unread-badge chat-unread-badge--${size}${className ? ` ${className}` : ''}`}
            aria-label={`${unreadTotal.toLocaleString('fa-IR')} پیام خوانده‌نشده`}
        >
            <span className="chat-unread-badge__value" aria-hidden="true">{label}</span>
        </span>
    );
}
