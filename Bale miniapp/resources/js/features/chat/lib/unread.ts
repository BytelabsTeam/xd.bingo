import type { ChatMessage } from '../types';

/**
 * Find the id of the oldest unread partner message among the loaded list.
 * Walks newest-to-oldest, counting only non-system messages from others.
 */
export function findFirstUnreadMessageId(
    messages: ChatMessage[],
    unreadCount: number,
    currentUserId: number | null,
): number | null {
    if (unreadCount <= 0 || messages.length === 0) {
        return null;
    }

    let counted = 0;
    let firstUnreadId: number | null = null;

    for (let i = messages.length - 1; i >= 0; i--) {
        const message = messages[i];
        if (message.content_type === 'System') {
            continue;
        }
        if (currentUserId != null && message.sender_id === currentUserId) {
            continue;
        }
        counted++;
        firstUnreadId = message.id != null && message.id > 0 ? message.id : firstUnreadId;
        if (counted >= unreadCount) {
            break;
        }
    }

    return counted > 0 ? firstUnreadId : null;
}
