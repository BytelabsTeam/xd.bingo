import type { ChatMessagePersistedPayload } from '@/types/api';

type PersistWaiter = {
    resolve: (payload: ChatMessagePersistedPayload) => void;
    reject: (error: Error) => void;
    timer: number;
};

const waiters = new Map<string, PersistWaiter>();

export const CHAT_PERSIST_WAIT_MS = 15_000;

export function waitForChatMessagePersisted(
    clientMessageId: string,
    timeoutMs: number = CHAT_PERSIST_WAIT_MS,
): Promise<ChatMessagePersistedPayload> {
    const existing = waiters.get(clientMessageId);
    if (existing) {
        clearTimeout(existing.timer);
        waiters.delete(clientMessageId);
    }

    return new Promise((resolve, reject) => {
        const timer = window.setTimeout(() => {
            waiters.delete(clientMessageId);
            reject(new Error('Chat message persist timed out'));
        }, timeoutMs);

        waiters.set(clientMessageId, { resolve, reject, timer });
    });
}

export function resolveChatMessagePersisted(payload: ChatMessagePersistedPayload): void {
    const waiter = waiters.get(payload.client_message_id);
    if (!waiter) {
        return;
    }

    clearTimeout(waiter.timer);
    waiters.delete(payload.client_message_id);
    waiter.resolve(payload);
}

export function rejectChatMessagePersisted(clientMessageId: string, error: Error): void {
    const waiter = waiters.get(clientMessageId);
    if (!waiter) {
        return;
    }

    clearTimeout(waiter.timer);
    waiters.delete(clientMessageId);
    waiter.reject(error);
}
