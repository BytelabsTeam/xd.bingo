import type { ChatMessage, ChatMessageReplyPreview } from '@/types/api';
import { isLocalChatMessage, isPendingOrFailed } from '@/lib/chat-local-message';

export function resolveStoredReplyFields(message: ChatMessage): {
    reply_to_message_id: number | null;
    reply_to_client_message_id?: string | null;
} {
    if (message.reply_to_client_message_id) {
        return {
            reply_to_message_id: null,
            reply_to_client_message_id: message.reply_to_client_message_id,
        };
    }

    if (message.reply_to_message_id != null && message.reply_to_message_id > 0) {
        return { reply_to_message_id: message.reply_to_message_id };
    }

    return { reply_to_message_id: null };
}

export function buildMessageLookupMaps(messages: ChatMessage[]): {
    byId: Map<number, ChatMessage>;
    byClientId: Map<string, ChatMessage>;
} {
    const byId = new Map<number, ChatMessage>();
    const byClientId = new Map<string, ChatMessage>();

    for (const message of messages) {
        if (message.id != null) {
            byId.set(message.id, message);
        }
        if (message.client_message_id) {
            byClientId.set(message.client_message_id, message);
        }
    }

    return { byId, byClientId };
}

export function resolveOutboundReplyFields(replyTo?: ChatMessage | null): {
    reply_to_message_id: number | null;
    reply_to_client_message_id?: string | null;
} {
    if (!replyTo) {
        return { reply_to_message_id: null };
    }

    if (replyTo.id != null && replyTo.id > 0) {
        return { reply_to_message_id: replyTo.id };
    }

    if (replyTo.client_message_id) {
        return {
            reply_to_message_id: null,
            reply_to_client_message_id: replyTo.client_message_id,
        };
    }

    return { reply_to_message_id: replyTo.id ?? null };
}

export function resolveMessageReplyPreview(
    message: ChatMessage,
    byId: Map<number, ChatMessage>,
    byClientId?: Map<string, ChatMessage>,
): ChatMessageReplyPreview | null {
    if (message.reply_to) {
        return message.reply_to;
    }

    const parentId = message.reply_to_message_id;
    if (parentId != null) {
        const parent = byId.get(parentId);
        if (parent) {
            return {
                id: parent.id ?? parentId,
                sender_id: parent.sender_id,
                body: parent.body,
                content_type: parent.content_type,
                media_ref: parent.media_ref ?? null,
            };
        }
    }

    const parentClientId = message.reply_to_client_message_id;
    if (parentClientId && byClientId) {
        const parent = byClientId.get(parentClientId);
        if (parent) {
            return {
                id: parent.id ?? 0,
                sender_id: parent.sender_id,
                body: parent.body,
                content_type: parent.content_type,
                media_ref: parent.media_ref ?? null,
            };
        }
    }

    return null;
}

/** Preserve local/ephemeral content when server row is id-only (e.g. .ChatMessagePersisted). */
export function mergeServerMessageFields(prev: ChatMessage, incoming: ChatMessage): ChatMessage {
    return {
        ...prev,
        ...incoming,
        client_message_id: incoming.client_message_id ?? prev.client_message_id,
        body: incoming.body ?? prev.body,
        media_ref: incoming.media_ref ?? prev.media_ref,
        media_kind: incoming.media_kind ?? prev.media_kind,
        media_url: incoming.media_url ?? prev.media_url,
        thumbnail_url: incoming.thumbnail_url ?? prev.thumbnail_url,
        content_type: incoming.content_type ?? prev.content_type,
        sender_id: incoming.sender_id ?? prev.sender_id,
        send_status:
            prev.send_status === 'sent'
                ? 'sent'
                : prev.send_status === 'pending'
                  ? 'pending'
                  : incoming.send_status ?? prev.send_status,
        send_error: incoming.send_error ?? prev.send_error ?? null,
        read_state:
            prev.send_status === 'pending'
                ? prev.read_state
                : incoming.read_state ?? prev.read_state,
        reply_to: incoming.reply_to ?? prev.reply_to ?? null,
        reply_to_client_message_id:
            incoming.reply_to_client_message_id ?? prev.reply_to_client_message_id ?? null,
        reactions: incoming.reactions !== undefined ? incoming.reactions : prev.reactions,
        is_read: incoming.is_read !== undefined ? incoming.is_read : prev.is_read,
        id:
            incoming.id != null && incoming.id > 0
                ? incoming.id
                : prev.id ?? incoming.id,
        created_at: incoming.created_at ?? prev.created_at,
    };
}

/** Merge polled/older pages without dropping nested reply/reaction fields or local pending rows. */
export function mergeMessagesById(existing: ChatMessage[], incoming: ChatMessage[]): ChatMessage[] {
    const locals = existing.filter((m) => isLocalChatMessage(m) || isPendingOrFailed(m));
    const localsByClientId = new Map<string, ChatMessage>();
    for (const local of locals) {
        if (local.client_message_id) {
            localsByClientId.set(local.client_message_id, local);
        }
    }

    const map = new Map<number, ChatMessage>();
    const ephemeral: ChatMessage[] = [];

    for (const message of existing) {
        if (isLocalChatMessage(message)) {
            continue;
        }
        if (message.id == null || message.id <= 0) {
            continue;
        }
        map.set(message.id, message);
    }

    for (const message of incoming) {
        if (message.id == null || message.id <= 0) {
            if (
                message.client_message_id
                && !ephemeral.some((row) => row.client_message_id === message.client_message_id)
            ) {
                ephemeral.push(message);
            }
            continue;
        }

        const prev = map.get(message.id);
        const localByClientId = message.client_message_id
            ? localsByClientId.get(message.client_message_id)
            : undefined;
        const base = prev ?? localByClientId;

        if (!base) {
            map.set(message.id, message);
            continue;
        }

        map.set(message.id, mergeServerMessageFields(base, message));
    }

    const incomingClientIds = new Set(
        incoming.map((m) => m.client_message_id).filter((id): id is string => Boolean(id)),
    );

    const retainedLocals = locals.filter((local) => {
        if (local.client_message_id && incomingClientIds.has(local.client_message_id)) {
            const incomingRow = incoming.find(
                (row) => row.client_message_id === local.client_message_id,
            );
            if (incomingRow?.id != null && incomingRow.id > 0) {
                return false;
            }
        }
        if (local.id != null && local.id > 0) {
            return !map.has(local.id);
        }

        const hasMatchingServerRow = [...map.values()].some(
            (server) =>
                server.id != null &&
                server.id > 0 &&
                server.sender_id === local.sender_id &&
                server.content_type === local.content_type &&
                server.body === local.body &&
                Math.abs(Date.parse(server.created_at) - Date.parse(local.created_at)) < 60_000,
        );

        return !hasMatchingServerRow;
    });

    return [...map.values(), ...ephemeral, ...retainedLocals].sort((a, b) => {
        const timeDiff = Date.parse(a.created_at) - Date.parse(b.created_at);
        if (timeDiff !== 0) {
            return timeDiff;
        }
        return (a.id ?? 0) - (b.id ?? 0);
    });
}

export function findLocalByClientId(
    messages: ChatMessage[],
    clientMessageId: string,
): ChatMessage | undefined {
    return messages.find((m) => m.client_message_id === clientMessageId);
}

export function upsertLocalMessage(existing: ChatMessage[], message: ChatMessage): ChatMessage[] {
    const without = existing.filter(
        (m) =>
            m.id !== message.id &&
            !(message.client_message_id && m.client_message_id === message.client_message_id),
    );
    return [...without, message].sort((a, b) => {
        const timeDiff = Date.parse(a.created_at) - Date.parse(b.created_at);
        if (timeDiff !== 0) {
            return timeDiff;
        }
        return a.id - b.id;
    });
}
