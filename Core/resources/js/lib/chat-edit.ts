/** Client-side mirror of nahsenas.chat_send.edit_window_seconds (48h). */
export const CHAT_EDIT_WINDOW_MS = 48 * 60 * 60 * 1000;

export function isWithinChatEditWindow(createdAt: string | null | undefined, nowMs = Date.now()): boolean {
    if (!createdAt) {
        return true;
    }

    const createdMs = Date.parse(createdAt);
    if (Number.isNaN(createdMs)) {
        return true;
    }

    return nowMs - createdMs <= CHAT_EDIT_WINDOW_MS;
}

export function canEditChatMessage(message: {
    isOwn?: boolean;
    content_type?: string;
    typing?: boolean;
    created_at?: string | null;
}): boolean {
    if (!message.isOwn || message.typing) {
        return false;
    }

    if (message.content_type !== 'Text' && message.content_type !== 'Media') {
        return false;
    }

    return isWithinChatEditWindow(message.created_at);
}
