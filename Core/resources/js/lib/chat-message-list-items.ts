import type { ChatBubbleMessage } from '@/components/chat/ChatBubble';
import { isSameCalendarDay } from '@/lib/utils';

export type ChatListRenderItem =
    | { type: 'date'; key: string; label: string }
    | {
          type: 'message';
          key: string;
          message: ChatBubbleMessage;
          isFirstInGroup: boolean;
          isLastInGroup: boolean;
      };

function isSameGroup(a: ChatBubbleMessage, b: ChatBubbleMessage): boolean {
    if (a.content_type === 'System' || b.content_type === 'System') return false;
    return a.isOwn === b.isOwn && a.sender_id === b.sender_id;
}

export function buildChatListRenderItems(
    messages: ChatBubbleMessage[],
    formatDayLabel: (iso: string) => string,
): ChatListRenderItem[] {
    const items: ChatListRenderItem[] = [];

    messages.forEach((msg, index) => {
        const prev = index > 0 ? messages[index - 1] : null;
        const next = index < messages.length - 1 ? messages[index + 1] : null;
        const showDate = !prev || !isSameCalendarDay(prev.created_at, msg.created_at);

        if (showDate) {
            const createdAt = msg.created_at ?? '';
            items.push({
                type: 'date',
                key: `date-${createdAt.slice(0, 10)}-${msg.id}`,
                label: formatDayLabel(createdAt || new Date().toISOString()),
            });
        }

        items.push({
            type: 'message',
            key: `msg-${msg.id}`,
            message: msg,
            isFirstInGroup:
                msg.content_type === 'System' || !prev || !isSameGroup(prev, msg),
            isLastInGroup:
                msg.content_type === 'System' || !next || !isSameGroup(msg, next),
        });
    });

    return items;
}

/** Rough height estimate for virtualizer before measure. */
export function estimateChatListItemSize(item: ChatListRenderItem): number {
    if (item.type === 'date') {
        return 36;
    }
    const msg = item.message;
    if (msg.content_type === 'System') {
        if (msg.system_event?.startsWith('Tod')) {
            return 72;
        }
        return 40;
    }
    if (msg.content_type === 'Media') {
        return msg.media_kind === 'Voice' ? 72 : 220;
    }
    const lines = Math.ceil((msg.body?.length ?? 0) / 40);
    return 56 + lines * 20;
}
