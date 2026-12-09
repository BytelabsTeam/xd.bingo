import type { ChatMessage, ChatMessageDeliveryError } from '@/types/api';

export function hasChatDeliveryWarning(message: ChatMessage): boolean {
    return message.error?.delivery === 'webhook_failed';
}

export function stripChatMessageMeta(message: ChatMessage): ChatMessage {
    if (message.error == null) {
        return message;
    }

    const { error: _error, ...rest } = message;
    return rest;
}

export type { ChatMessageDeliveryError };
