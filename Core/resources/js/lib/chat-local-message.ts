import type { ChatMessage } from '@/types/api';

let nextTempMessageId = -1;

export function allocateTempMessageId(): number {
    nextTempMessageId -= 1;
    return nextTempMessageId;
}

export function createClientMessageId(): string {
    return crypto.randomUUID();
}

/** Stable negative Dexie primary key for inbound ephemeral rows (id null on the wire). */
export function stableTempIdFromClientMessageId(clientMessageId: string): number {
    let hash = 0;
    for (let i = 0; i < clientMessageId.length; i += 1) {
        hash = (hash * 31 + clientMessageId.charCodeAt(i)) | 0;
    }
    if (hash === 0) {
        return -1;
    }

    return hash > 0 ? -hash : hash;
}

export function ensureEphemeralStorageId(message: ChatMessage): ChatMessage {
    if (message.id != null && message.id !== 0) {
        return message;
    }

    if (!message.client_message_id) {
        return message;
    }

    return {
        ...message,
        id: stableTempIdFromClientMessageId(message.client_message_id),
    };
}

export function isLocalChatMessage(message: ChatMessage): boolean {
    return message.id != null && message.id < 0;
}

export function isPendingOrFailed(message: ChatMessage): boolean {
    return message.send_status === 'pending' || message.send_status === 'failed';
}
