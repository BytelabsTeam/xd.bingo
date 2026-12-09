import type { ChatMessage, ChatMessagePersistedPayload, ChatReactionGroup } from '../types';
import { resolveMergedBody, resolveMergedEditedAt } from '../lib/messages';

/** Raw WebSocket chat event shape (contract 2.0.0 lean payload; 2.13 may omit id). */
export interface RealtimeChatMessagePayload {
    realtime_payload_version?: number;
    id: number | null;
    session_id: number;
    sender_id: number;
    content_type: ChatMessage['content_type'];
    body?: string | null;
    media_ref?: string | null;
    media_kind?: ChatMessage['media_kind'];
    media_url?: string | null;
    thumbnail_ref?: string | null;
    thumbnail_url?: string | null;
    media_view_mode?: ChatMessage['media_view_mode'];
    media_view_duration_seconds?: number | null;
    media_state?: ChatMessage['media_state'];
    system_event?: string | null;
    metadata?: ChatMessage['metadata'];
    reply_to_message_id?: number | null;
    reply_to_client_message_id?: string | null;
    reply_to?: ChatMessage['reply_to'];
    reactions?: ChatReactionGroup[];
    read_state?: ChatMessage['read_state'];
    is_read?: boolean;
    client_message_id?: string;
    created_at: string;
    edited_at?: string | null;
    is_edited?: boolean;
}

/**
 * Whisper / client-event payloads are nested under `data` on the wire
 * (`client-send-message` → `{ data: { body, … } }`). Server broadcasts are flat.
 * Always prefer a nested `data` object when it carries message fields.
 */
export function unwrapRealtimePayload(raw: unknown): Record<string, unknown> {
    if (!raw || typeof raw !== 'object') {
        return {};
    }
    const root = raw as Record<string, unknown>;
    const nested = root.data;
    if (nested && typeof nested === 'object' && !Array.isArray(nested)) {
        const data = nested as Record<string, unknown>;
        // Trust whisper/client-send-message `data` for body and core fields.
        if (
            'body' in data ||
            'client_message_id' in data ||
            'content_type' in data ||
            'session_id' in data
        ) {
            return { ...root, ...data };
        }
    }
    return root;
}

/** Non-empty string body from a payload (top-level or nested `data.body`). */
export function extractMessageBody(raw: unknown): string | null {
    const payload = unwrapRealtimePayload(raw);
    const body = payload.body;
    if (typeof body === 'string' && body.length > 0) {
        return body;
    }
    return null;
}

function coalesceText(
    incoming: string | null | undefined,
    existing: string | null | undefined,
): string | null | undefined {
    if (typeof incoming === 'string' && incoming.length > 0) {
        return incoming;
    }
    if (incoming === null && (existing === undefined || existing === null || existing === '')) {
        return null;
    }
    if (existing !== undefined && existing !== null && existing !== '') {
        return existing;
    }
    return incoming !== undefined ? incoming : existing;
}

const PRESERVE_ON_LEAN_V2: (keyof ChatMessage)[] = [
    'reactions',
    'read_state',
    'is_read',
    'media_view_mode',
    'media_view_duration_seconds',
    'media_state',
    'media_url',
    'thumbnail_url',
];

function isLeanV2(payload: RealtimeChatMessagePayload): boolean {
    return payload.realtime_payload_version === 2;
}

function emptyReactions(reactions: ChatReactionGroup[] | undefined): boolean {
    return !reactions || reactions.length === 0;
}

/**
 * Normalize a WebSocket chat payload into a {@link ChatMessage}.
 * Lean v2 payloads omit heavy denorm; preserve rich fields from an existing store row.
 * Never clobber a known non-empty `body` with null/empty from a lean/partial event.
 * When both sides have text, prefer newer edit metadata (contract 3.10.0).
 */
export function normalizeRealtimeMessage(
    raw: unknown,
    existing?: ChatMessage | null,
): ChatMessage {
    const payload = unwrapRealtimePayload(raw) as unknown as RealtimeChatMessagePayload;
    const lean = isLeanV2(payload);
    const payloadBody = extractMessageBody(raw) ?? payload.body;
    const body = existing
        ? resolveMergedBody(
              {
                  body: existing.body,
                  edited_at: existing.edited_at,
                  is_edited: existing.is_edited,
              },
              {
                  body: payloadBody,
                  edited_at: payload.edited_at,
                  is_edited: payload.is_edited,
              },
          )
        : coalesceText(payloadBody, undefined);

    const edited_at = existing
        ? resolveMergedEditedAt(
              { edited_at: existing.edited_at },
              { edited_at: payload.edited_at ?? null },
          )
        : (payload.edited_at ?? null);

    const message: ChatMessage = {
        id: payload.id ?? null,
        session_id: payload.session_id,
        sender_id: payload.sender_id,
        content_type: payload.content_type,
        body,
        media_ref: payload.media_ref,
        media_kind: payload.media_kind,
        media_url: payload.media_url,
        thumbnail_ref: payload.thumbnail_ref,
        thumbnail_url: payload.thumbnail_url,
        media_view_mode: payload.media_view_mode,
        media_view_duration_seconds: payload.media_view_duration_seconds,
        media_state: payload.media_state,
        system_event: payload.system_event,
        metadata: (payload as { metadata?: ChatMessage['metadata'] }).metadata ?? existing?.metadata ?? null,
        reply_to_message_id: payload.reply_to_message_id,
        reply_to_client_message_id: payload.reply_to_client_message_id,
        reply_to: payload.reply_to,
        reactions: payload.reactions,
        read_state: payload.read_state,
        is_read: payload.is_read,
        client_message_id: payload.client_message_id,
        created_at: payload.created_at,
        edited_at,
        is_edited: Boolean(
            edited_at || payload.is_edited || payload.edited_at || existing?.is_edited || existing?.edited_at,
        ),
    };

    if (existing) {
        for (const key of PRESERVE_ON_LEAN_V2) {
            const incoming = message[key];
            const shouldPreserve =
                lean &&
                (key === 'media_state'
                    ? incoming !== 'expired' && (incoming === undefined || incoming === null)
                    : key === 'reactions'
                      ? emptyReactions(incoming as ChatReactionGroup[] | undefined)
                      : incoming === undefined || incoming === null);

            if (shouldPreserve && existing[key] !== undefined) {
                (message as unknown as Record<string, unknown>)[key] = existing[key];
            }
        }
        if (!message.client_message_id && existing.client_message_id) {
            message.client_message_id = existing.client_message_id;
        }
        if (!message.reply_to && existing.reply_to) {
            message.reply_to = existing.reply_to;
        }
        if (existing._local) {
            message._local = existing._local;
        }
        if (existing._sendState && message.id == null) {
            message._sendState = existing._sendState === 'pending' ? 'sent' : existing._sendState;
        }
        // Partial WS events: never wipe known text with null/empty; edit-freshness already applied above.
        if (!nonEmptyPayloadBody(message.body) && nonEmptyPayloadBody(existing.body)) {
            message.body = existing.body;
        }
        if (!message.media_ref && existing.media_ref) {
            message.media_ref = existing.media_ref;
        }
        if (!message.media_kind && existing.media_kind) {
            message.media_kind = existing.media_kind;
        }
        if (!message.content_type && existing.content_type) {
            message.content_type = existing.content_type;
        }
    } else if (lean && emptyReactions(message.reactions)) {
        delete message.reactions;
    }

    return message;
}

function nonEmptyPayloadBody(body: string | null | undefined): body is string {
    return typeof body === 'string' && body.length > 0;
}

/**
 * Build an ephemeral inbound row from a `client-send-message` whisper
 * (`data.body` is authoritative before `.ChatMessageReceived` / persist).
 */
export function messageFromSendWhisper(
    sessionId: number,
    raw: unknown,
    senderId?: number | null,
): ChatMessage | null {
    const data = unwrapRealtimePayload(raw);
    const clientMessageId = data.client_message_id;
    if (typeof clientMessageId !== 'string' || !clientMessageId) {
        return null;
    }

    const contentType = (data.content_type as ChatMessage['content_type'] | undefined) ?? 'Text';
    const body = extractMessageBody(raw);

    return {
        id: null,
        session_id: sessionId,
        sender_id: typeof data.sender_id === 'number' ? data.sender_id : (senderId ?? 0),
        content_type: contentType,
        body,
        media_ref: typeof data.media_ref === 'string' ? data.media_ref : null,
        media_kind: (data.media_kind as ChatMessage['media_kind']) ?? null,
        media_view_mode: (data.media_view_mode as ChatMessage['media_view_mode']) ?? 'Normal',
        media_view_duration_seconds:
            typeof data.media_view_duration_seconds === 'number'
                ? data.media_view_duration_seconds
                : null,
        reply_to_message_id:
            typeof data.reply_to_message_id === 'number' ? data.reply_to_message_id : null,
        reply_to_client_message_id:
            typeof data.reply_to_client_message_id === 'string'
                ? data.reply_to_client_message_id
                : null,
        client_message_id: clientMessageId,
        created_at: new Date().toISOString(),
        _local: false,
        _sendState: 'sent',
    };
}

/**
 * Apply `.ChatMessagePersisted` onto an existing ephemeral/local row (contract 5.17.0).
 * Requires a prior row — callers must entry-sync when missing (never invent empty stubs).
 */
export function applyPersistedPayload(
    existing: ChatMessage,
    payload: ChatMessagePersistedPayload,
): ChatMessage {
    return {
        ...existing,
        id: payload.id,
        session_id: payload.session_id,
        client_message_id: payload.client_message_id,
        reply_to_message_id:
            payload.reply_to_message_id !== undefined
                ? payload.reply_to_message_id
                : existing.reply_to_message_id,
        reply_to: payload.reply_to !== undefined ? payload.reply_to : existing.reply_to,
        created_at: payload.created_at ?? existing.created_at,
        ...(payload.body !== undefined ? { body: payload.body } : {}),
        ...(payload.edited_at !== undefined
            ? {
                  edited_at: payload.edited_at,
                  is_edited: Boolean(payload.is_edited ?? payload.edited_at),
              }
            : {}),
        ...(payload.sender_id !== undefined ? { sender_id: payload.sender_id ?? existing.sender_id } : {}),
        ...(payload.content_type !== undefined ? { content_type: payload.content_type } : {}),
        ...(payload.media_ref !== undefined ? { media_ref: payload.media_ref } : {}),
        ...(payload.media_kind !== undefined ? { media_kind: payload.media_kind } : {}),
        ...(payload.media_view_mode !== undefined ? { media_view_mode: payload.media_view_mode } : {}),
        ...(payload.media_view_duration_seconds !== undefined
            ? { media_view_duration_seconds: payload.media_view_duration_seconds }
            : {}),
        media_url: existing.media_url,
        thumbnail_url: existing.thumbnail_url,
        _local: false,
        _sendState: 'sent',
        reply_to_client_message_id: undefined,
    };
}

/** Log a warning when Core advertises an unknown realtime payload version. */
export function warnUnknownPayloadVersion(version: number | undefined, supported = 2): void {
    if (version != null && version !== supported) {
        console.warn(
            `[chat-realtime] Unsupported realtime_payload_version=${version} (expected ${supported}).`,
        );
    }
}
