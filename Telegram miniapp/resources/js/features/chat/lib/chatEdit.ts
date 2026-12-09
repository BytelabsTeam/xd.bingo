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

/**
 * Gate for the Edit action (contract 3.10.0).
 * Own Text/Media only, within 48h; System and failed locals are excluded.
 */
export function canEditChatMessage(message: {
    sender_id: number;
    content_type?: string;
    created_at?: string | null;
    _local?: boolean;
    _sendState?: string;
}, currentUserId: number | null, nowMs = Date.now()): boolean {
    if (currentUserId == null || message.sender_id !== currentUserId) {
        return false;
    }

    if (message._local && message._sendState === 'failed') {
        return false;
    }

    if (message.content_type !== 'Text' && message.content_type !== 'Media') {
        return false;
    }

    return isWithinChatEditWindow(message.created_at, nowMs);
}
