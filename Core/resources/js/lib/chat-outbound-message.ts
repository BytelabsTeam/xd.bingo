import {
    buildMessageLookupMaps,
    findLocalByClientId,
    mergeMessagesById,
    mergeServerMessageFields,
    resolveMessageReplyPreview,
    resolveOutboundReplyFields,
    upsertLocalMessage,
} from '@/lib/chat-message-reply';
import {
    allocateTempMessageId,
    createClientMessageId,
    ensureEphemeralStorageId,
} from '@/lib/chat-local-message';
import { removeOutbox, writeOutbox } from '@/lib/chat-message-store';
import {
    CHAT_PERSIST_WAIT_MS,
    waitForChatMessagePersisted,
} from '@/lib/chat-persist-waiters';
import { RealtimeNotConnectedError } from '@/lib/realtime-commands';
import type {
    ChatMessage,
    ChatMessagePersistedPayload,
    MediaKind,
    MediaViewMode,
} from '@/types/api';

function serializeOutboxPayload(message: ChatMessage): string {
    return JSON.stringify({
        session_id: message.session_id,
        content_type: message.content_type,
        body: message.body,
        media_ref: message.media_ref,
        media_kind: message.media_kind ?? null,
        reply_to_message_id: message.reply_to_message_id ?? null,
        reply_to_client_message_id: message.reply_to_client_message_id ?? null,
        media_view_mode: message.media_view_mode,
        media_view_duration_seconds: message.media_view_duration_seconds ?? null,
    });
}

async function persistOutbox(message: ChatMessage): Promise<void> {
    if (!message.client_message_id) {
        return;
    }
    await writeOutbox({
        client_message_id: message.client_message_id,
        session_id: message.session_id,
        payload: serializeOutboxPayload(message),
        status: 'pending',
        last_error: null,
    });
}

export function buildPendingTextMessage(params: {
    sessionId: number;
    senderId: number;
    body: string;
    replyTo?: ChatMessage | null;
    allMessages: ChatMessage[];
}): { clientMessageId: string; message: ChatMessage } {
    const clientMessageId = createClientMessageId();
    const { byId, byClientId } = buildMessageLookupMaps(params.allMessages);
    const replyFields = resolveOutboundReplyFields(params.replyTo);
    const replyPreview = params.replyTo
        ? resolveMessageReplyPreview(
              {
                  ...params.replyTo,
                  reply_to_message_id: replyFields.reply_to_message_id,
                  reply_to_client_message_id: replyFields.reply_to_client_message_id ?? null,
              },
              byId,
              byClientId,
          ) ?? resolveMessageReplyPreview(params.replyTo, byId, byClientId)
        : null;

    const message: ChatMessage = {
        id: allocateTempMessageId(),
        session_id: params.sessionId,
        sender_id: params.senderId,
        content_type: 'Text',
        body: params.body,
        media_ref: null,
        system_event: null,
        created_at: new Date().toISOString(),
        client_message_id: clientMessageId,
        send_status: 'pending',
        reply_to_message_id: replyFields.reply_to_message_id,
        reply_to_client_message_id: replyFields.reply_to_client_message_id ?? null,
        reply_to: replyPreview,
    };

    void persistOutbox(message);

    return { clientMessageId, message };
}

export function buildPendingMediaMessage(params: {
    sessionId: number;
    senderId: number;
    mediaKind: MediaKind;
    mediaUrl: string;
    mediaRef?: string | null;
    body?: string | null;
    replyTo?: ChatMessage | null;
    allMessages: ChatMessage[];
    mediaViewMode?: MediaViewMode;
    mediaViewDurationSeconds?: number | null;
}): { clientMessageId: string; message: ChatMessage } {
    const clientMessageId = createClientMessageId();
    const { byId, byClientId } = buildMessageLookupMaps(params.allMessages);
    const replyFields = resolveOutboundReplyFields(params.replyTo);
    const replyPreview = params.replyTo
        ? resolveMessageReplyPreview(
              {
                  ...params.replyTo,
                  reply_to_message_id: replyFields.reply_to_message_id,
                  reply_to_client_message_id: replyFields.reply_to_client_message_id ?? null,
              },
              byId,
              byClientId,
          ) ?? resolveMessageReplyPreview(params.replyTo, byId, byClientId)
        : null;

    const message: ChatMessage = {
        id: allocateTempMessageId(),
        session_id: params.sessionId,
        sender_id: params.senderId,
        content_type: 'Media',
        body: params.body ?? null,
        media_ref: params.mediaRef ?? null,
        media_kind: params.mediaKind,
        media_url: params.mediaUrl,
        media_view_mode: params.mediaViewMode ?? 'Normal',
        media_view_duration_seconds: params.mediaViewDurationSeconds ?? null,
        system_event: null,
        created_at: new Date().toISOString(),
        client_message_id: clientMessageId,
        send_status: 'pending',
        reply_to_message_id: replyFields.reply_to_message_id,
        reply_to_client_message_id: replyFields.reply_to_client_message_id ?? null,
        reply_to: replyPreview,
    };

    void persistOutbox(message);

    return { clientMessageId, message };
}

export function effectiveSendStatus(message: ChatMessage): ChatMessage['send_status'] | undefined {
    if (message.send_status === 'pending' || message.send_status === 'failed') {
        return message.send_status;
    }
    if (message.send_status === 'sent' || message.read_state != null) {
        return message.send_status;
    }
    return undefined;
}

export function chatMessageFromPersistedPayload(
    local: ChatMessage,
    payload: ChatMessagePersistedPayload,
): ChatMessage {
    return {
        ...local,
        id: payload.id,
        session_id: payload.session_id,
        reply_to_message_id: payload.reply_to_message_id ?? null,
        reply_to: payload.reply_to ?? null,
        created_at: payload.created_at ?? local.created_at ?? new Date().toISOString(),
        client_message_id: payload.client_message_id,
        ...(payload.body !== undefined ? { body: payload.body } : {}),
        ...(payload.edited_at !== undefined
            ? {
                  edited_at: payload.edited_at,
                  is_edited: Boolean(payload.is_edited ?? payload.edited_at),
              }
            : {}),
        ...(payload.sender_id !== undefined ? { sender_id: payload.sender_id } : {}),
        ...(payload.content_type !== undefined ? { content_type: payload.content_type } : {}),
        ...(payload.media_ref !== undefined ? { media_ref: payload.media_ref } : {}),
        ...(payload.media_kind !== undefined ? { media_kind: payload.media_kind } : {}),
        ...(payload.media_view_mode !== undefined ? { media_view_mode: payload.media_view_mode } : {}),
        ...(payload.media_view_duration_seconds !== undefined
            ? { media_view_duration_seconds: payload.media_view_duration_seconds }
            : {}),
    };
}

/** Mark an outbound row as sent, merging ephemeral WS echoes with the local optimistic row. */
export function acknowledgeSentInList(
    prev: ChatMessage[],
    serverMessage: ChatMessage,
    clientMessageId?: string,
): ChatMessage[] {
    const resolvedClientId = clientMessageId ?? serverMessage.client_message_id;
    const local = resolvedClientId ? findLocalByClientId(prev, resolvedClientId) : undefined;

    const normalized = ensureEphemeralStorageId({
        ...serverMessage,
        client_message_id: resolvedClientId ?? serverMessage.client_message_id,
        created_at: serverMessage.created_at ?? local?.created_at ?? new Date().toISOString(),
    });

    const next: ChatMessage = local
        ? {
              ...mergeServerMessageFields(local, normalized),
              send_status: 'sent',
              send_error: null,
              read_state: normalized.read_state ?? local.read_state ?? 'sent',
          }
        : {
              ...normalized,
              send_status: 'sent',
              send_error: null,
              read_state: normalized.read_state ?? 'sent',
          };

    if (local) {
        return upsertLocalMessage(
            prev.filter(
                (m) =>
                    m.id !== local.id
                    && m.id !== next.id
                    && m.client_message_id !== resolvedClientId,
            ),
            next,
        );
    }

    return mergeMessagesById(prev, [next]);
}

const inFlightDeliveries = new Set<string>();

export function isOutboundDeliveryInFlight(clientMessageId: string): boolean {
    return inFlightDeliveries.has(clientMessageId);
}

export async function deliverOutboundMessage(params: {
    clientMessageId: string;
    accept: () => Promise<void>;
    bindServerMessage: (clientMessageId: string, serverMessage: ChatMessage) => void;
    acknowledgeSent: (serverMessage: ChatMessage, clientMessageId?: string) => void;
    markFailed: (clientMessageId: string, error?: string | null) => void;
    wsConnected: boolean;
    onSuccess?: () => void;
    localMessage?: ChatMessage;
}): Promise<void> {
    if (inFlightDeliveries.has(params.clientMessageId)) {
        return;
    }

    inFlightDeliveries.add(params.clientMessageId);

    let accepted = false;

    try {
        await params.accept();
        accepted = true;

        if (params.localMessage) {
            params.acknowledgeSent(params.localMessage, params.clientMessageId);
        }

        params.onSuccess?.();

        const persisted = await waitForChatMessagePersisted(
            params.clientMessageId,
            CHAT_PERSIST_WAIT_MS,
        ).catch(() => null);

        if (!persisted) {
            return;
        }

        const serverMessage: ChatMessage = params.localMessage
            ? chatMessageFromPersistedPayload(params.localMessage, persisted)
            : {
                  id: persisted.id,
                  session_id: persisted.session_id,
                  sender_id: null,
                  content_type: 'Text',
                  body: null,
                  media_ref: null,
                  system_event: null,
                  created_at: persisted.created_at ?? new Date().toISOString(),
                  client_message_id: persisted.client_message_id,
                  reply_to_message_id: persisted.reply_to_message_id ?? null,
                  reply_to: persisted.reply_to ?? null,
              };

        params.bindServerMessage(params.clientMessageId, serverMessage);
        await removeOutbox(params.clientMessageId);
    } catch (error) {
        if (!accepted && !(error instanceof RealtimeNotConnectedError)) {
            params.markFailed(params.clientMessageId);
        }
    } finally {
        inFlightDeliveries.delete(params.clientMessageId);
    }
}
