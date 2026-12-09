import type { ChatMessage, ChatMessagePersistedPayload, ChatReactionGroup } from '../types';
import { applyPersistedPayload } from '../realtime/payload';

export function hasServerId(message: ChatMessage): boolean {
    return message.id != null && message.id > 0;
}

export function isUnpersistedMessage(message: ChatMessage): boolean {
    return Boolean(message.client_message_id) && !hasServerId(message);
}

/** Window for matching orphan ephemerals to confirmed rows (DirectChat REST race). */
const CONTENT_DEDUPE_WINDOW_MS = 60_000;

/** Device-clock allowance when the confirmed row is stamped before our optimistic row. */
const LOCAL_CLOCK_SKEW_MS = 5 * 60_000;

/**
 * Fallback when a confirmed list/poll row has no `client_message_id` (pre-5.7.0
 * history, system rows, inbound integration traffic). Prefer matching on
 * `client_message_id` in `mergeMessagesById` whenever Core returns it (5.7.0+).
 */
export function matchesConfirmedContent(local: ChatMessage, server: ChatMessage): boolean {
    if (!hasServerId(server)) {
        return false;
    }
    if (server.sender_id !== local.sender_id || server.content_type !== local.content_type) {
        return false;
    }
    if (server.body !== local.body) {
        return false;
    }
    if (local.content_type === 'Media' && local.media_ref && server.media_ref !== local.media_ref) {
        return false;
    }
    const localTs = Date.parse(local.created_at);
    const serverTs = Date.parse(server.created_at);
    if (!Number.isFinite(localTs) || !Number.isFinite(serverTs)) {
        return false;
    }
    // Our own optimistic rows persist asynchronously (DirectChat 202 + queued persist) and
    // the list sync that finally carries the confirmed row can arrive arbitrarily later, so
    // an upper bound would strand the local row forever. Only guard the other direction, so
    // a new send never matches an older message with the same text.
    if (local._local) {
        return serverTs >= localTs - LOCAL_CLOCK_SKEW_MS;
    }
    return Math.abs(serverTs - localTs) < CONTENT_DEDUPE_WINDOW_MS;
}

/** Unix ms from `edited_at`, or 0 when missing/invalid. */
export function editedAtMs(message: {
    edited_at?: string | null;
    is_edited?: boolean;
}): number {
    if (!message.edited_at) {
        return 0;
    }
    const ms = Date.parse(message.edited_at);
    return Number.isFinite(ms) ? ms : 0;
}

function nonEmptyBody(body: string | null | undefined): string | null {
    return typeof body === 'string' && body.length > 0 ? body : null;
}

function hasEditMarkers(message: {
    edited_at?: string | null;
    is_edited?: boolean;
}): boolean {
    return Boolean(message.is_edited || message.edited_at);
}

/**
 * Prefer newer edit metadata when both sides have text (contract 3.10.0).
 * Prevents a stale list/WS row from overwriting an edited body while leaving is_edited.
 */
export function resolveMergedBody(
    base: { body?: string | null; edited_at?: string | null; is_edited?: boolean },
    incoming: { body?: string | null; edited_at?: string | null; is_edited?: boolean },
): string | null | undefined {
    const inBody = nonEmptyBody(incoming.body);
    const baseBody = nonEmptyBody(base.body);

    if (!inBody) {
        return base.body ?? incoming.body;
    }
    if (!baseBody) {
        return inBody;
    }

    const inEdited = editedAtMs(incoming);
    const baseEdited = editedAtMs(base);

    if (baseEdited > inEdited) {
        return baseBody;
    }
    if (inEdited > baseEdited) {
        return inBody;
    }
    // Same edit clock (or neither timestamped): keep local edited body over unedited stale list.
    if (hasEditMarkers(base) && !hasEditMarkers(incoming)) {
        return baseBody;
    }

    return inBody;
}

export function resolveMergedEditedAt(
    base: { edited_at?: string | null },
    incoming: { edited_at?: string | null },
): string | null {
    const baseMs = editedAtMs(base);
    const inMs = editedAtMs(incoming);
    if (inMs > baseMs) {
        return incoming.edited_at ?? null;
    }
    if (baseMs > 0) {
        return base.edited_at ?? null;
    }
    return incoming.edited_at ?? base.edited_at ?? null;
}

/**
 * Merge incoming messages into an existing list.
 * - Server rows keyed by id
 * - Ephemeral / local rows keyed by client_message_id until persist
 * - Keep true unpersisted ephemerals when merging an entry window
 * - Drop content-matched orphans (same sender/body/time as a confirmed row)
 */
export function mergeMessagesById(existing: ChatMessage[], incoming: ChatMessage[]): ChatMessage[] {
    const byId = new Map<number, ChatMessage>();
    const byClientId = new Map<string, ChatMessage>();
    const localsWithoutCid: ChatMessage[] = [];

    const mergeRow = (base: ChatMessage, incoming: ChatMessage): ChatMessage => {
        const body = resolveMergedBody(base, incoming);
        const edited_at = resolveMergedEditedAt(base, incoming);
        const is_edited = Boolean(
            edited_at || base.is_edited || incoming.is_edited || base.edited_at || incoming.edited_at,
        );
        const replyTo =
            incoming.reply_to &&
            (incoming.reply_to.body ||
                incoming.reply_to.content_type !== 'Text' ||
                incoming.reply_to.media_ref)
                ? incoming.reply_to
                : (incoming.reply_to ?? base.reply_to);

        return {
            ...base,
            ...incoming,
            body,
            edited_at,
            is_edited,
            reply_to: replyTo,
            media_ref: incoming.media_ref ?? base.media_ref,
            media_kind: incoming.media_kind ?? base.media_kind,
            media_url: incoming.media_url ?? base.media_url,
            thumbnail_url: incoming.thumbnail_url ?? base.thumbnail_url,
            content_type: incoming.content_type ?? base.content_type,
            client_message_id: incoming.client_message_id ?? base.client_message_id,
            id: incoming.id ?? base.id,
        };
    };

    const place = (msg: ChatMessage) => {
        if (!hasServerId(msg)) {
            if (msg.client_message_id) {
                const prev = byClientId.get(msg.client_message_id);
                byClientId.set(msg.client_message_id, prev ? mergeRow(prev, msg) : msg);
            } else {
                localsWithoutCid.push(msg);
            }
            return;
        }

        const id = msg.id as number;
        const prev = byId.get(id);
        const localTwin = msg.client_message_id ? byClientId.get(msg.client_message_id) : undefined;
        const base = prev ?? localTwin;
        byId.set(id, base ? { ...mergeRow(base, msg), _local: false, _sendState: 'sent' } : msg);
        if (msg.client_message_id) {
            byClientId.delete(msg.client_message_id);
        }
    };

    existing.forEach(place);
    incoming.forEach(place);

    // Drop client-keyed ephemerals that now have a matching server row via client id
    for (const server of byId.values()) {
        if (server.client_message_id) {
            byClientId.delete(server.client_message_id);
        }
    }

    const retainOrphan = (local: ChatMessage): boolean => {
        for (const [id, server] of byId) {
            if (!matchesConfirmedContent(local, server)) {
                continue;
            }
            if (local.client_message_id && !server.client_message_id) {
                byId.set(id, { ...server, client_message_id: local.client_message_id });
            }
            return false;
        }
        return true;
    };

    const pending = [...byClientId.values(), ...localsWithoutCid]
        .filter(retainOrphan)
        .sort((a, b) => Date.parse(a.created_at) - Date.parse(b.created_at));

    const confirmed = Array.from(byId.values()).sort((a, b) => (a.id as number) - (b.id as number));

    return [...confirmed, ...pending];
}

/** Rebind an ephemeral/local row to its server id after `.ChatMessagePersisted`. */
export function rebindPersistedMessage(
    existing: ChatMessage[],
    payload: ChatMessagePersistedPayload,
): ChatMessage[] | null {
    const prior = existing.find(
        (m) => m.client_message_id === payload.client_message_id || m.id === payload.id,
    );
    if (!prior) {
        return null;
    }

    const withoutTwin = existing.filter(
        (m) =>
            !(m.client_message_id === payload.client_message_id && !hasServerId(m)) &&
            m.id !== payload.id,
    );
    return mergeMessagesById(withoutTwin, [applyPersistedPayload(prior, payload)]);
}

/**
 * Optimistic-send correlation id. Core validates `client_message_id` as a real
 * UUID, so we must emit one (a `c_<ts>_<n>` string is rejected with 422).
 */
export function newClientMessageId(): string {
    const c = globalThis.crypto;
    if (c && typeof c.randomUUID === 'function') {
        return c.randomUUID();
    }
    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (ch) => {
        const r = (Math.random() * 16) | 0;
        const v = ch === 'x' ? r : (r & 0x3) | 0x8;
        return v.toString(16);
    });
}

/**
 * Fill in `reply_to` previews for messages that only carry `reply_to_message_id`
 * / `reply_to_client_message_id`, or whose nested `reply_to` arrived without body.
 */
export function enrichReplies(messages: ChatMessage[]): ChatMessage[] {
    const byId = new Map<number, ChatMessage>();
    const byClientId = new Map<string, ChatMessage>();
    for (const m of messages) {
        if (hasServerId(m)) {
            byId.set(m.id as number, m);
        }
        if (m.client_message_id) {
            byClientId.set(m.client_message_id, m);
        }
    }

    const previewFrom = (parent: ChatMessage, fallbackId?: number | null) => ({
        id: hasServerId(parent) ? (parent.id as number) : (fallbackId ?? 0),
        sender_id: parent.sender_id,
        content_type: parent.content_type,
        body: parent.body,
        media_ref: parent.media_ref,
        media_kind: parent.media_kind,
    });

    const replyPreviewEmpty = (reply: ChatMessage['reply_to']): boolean => {
        if (!reply) {
            return true;
        }
        if (reply.content_type === 'Text') {
            return !reply.body;
        }
        return !reply.media_ref && !reply.media_kind && !reply.body;
    };

    let changed = false;
    const next = messages.map((m) => {
        if (m.reply_to && !replyPreviewEmpty(m.reply_to)) {
            return m;
        }

        if (m.reply_to_message_id) {
            const parent = byId.get(m.reply_to_message_id);
            if (parent) {
                changed = true;
                return { ...m, reply_to: previewFrom(parent, m.reply_to_message_id) };
            }
        }

        if (m.reply_to_client_message_id) {
            const parent = byClientId.get(m.reply_to_client_message_id);
            if (parent) {
                changed = true;
                return { ...m, reply_to: previewFrom(parent) };
            }
        }

        return m;
    });

    return changed ? next : messages;
}

/** Nested reply stub for optimistic outbound rows (so the quote isn't blank pre-persist). */
export function replyPreviewFromParent(parent: ChatMessage | null | undefined): ChatMessage['reply_to'] {
    if (!parent) {
        return null;
    }
    return {
        id: hasServerId(parent) ? (parent.id as number) : 0,
        sender_id: parent.sender_id,
        content_type: parent.content_type,
        body: parent.body,
        media_ref: parent.media_ref,
        media_kind: parent.media_kind,
    };
}

/** Newest page size for thread open / reconnect (contract entry window). */
export const ENTRY_MESSAGE_WINDOW = 20;

/**
 * Keep only the newest `maxServerCount` persisted rows plus any unpersisted
 * ephemerals — used when opening a thread so prior scroll-up history is not
 * dumped into the UI at once.
 */
export function trimToEntryWindow(
    messages: ChatMessage[],
    maxServerCount: number = ENTRY_MESSAGE_WINDOW,
): ChatMessage[] {
    if (messages.length === 0 || maxServerCount <= 0) {
        return messages;
    }
    const server: ChatMessage[] = [];
    const ephemeral: ChatMessage[] = [];
    for (const message of messages) {
        if (hasServerId(message)) {
            server.push(message);
        } else {
            ephemeral.push(message);
        }
    }
    if (server.length <= maxServerCount && ephemeral.length === 0) {
        return messages;
    }
    return mergeMessagesById(server.slice(-maxServerCount), ephemeral);
}

export function maxServerId(messages: ChatMessage[]): number {
    return messages.reduce((max, m) => (hasServerId(m) && (m.id as number) > max ? (m.id as number) : max), 0);
}

export function minServerId(messages: ChatMessage[]): number {
    return messages.reduce(
        (min, m) => (hasServerId(m) && (m.id as number) < min ? (m.id as number) : min),
        Number.MAX_SAFE_INTEGER,
    );
}

/** Normalise core's list/poll response (array or paginated) to ascending messages. */
export function normalizeMessages(response: unknown): ChatMessage[] {
    if (Array.isArray(response)) {
        return [...(response as ChatMessage[])].sort((a, b) => (a.id ?? 0) - (b.id ?? 0));
    }
    if (response && typeof response === 'object' && Array.isArray((response as { data?: unknown }).data)) {
        return [...((response as { data: ChatMessage[] }).data)].sort((a, b) => (a.id ?? 0) - (b.id ?? 0));
    }
    return [];
}

/** URL-safe base64 encoding for Core `GET /chat/media/{encodedRef}`. */
export function encodeMediaRef(mediaRef: string): string {
    return btoa(mediaRef).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
}

/**
 * Fill missing `media_url` on lean list rows (contract v2.1) via Core media resolve.
 */
export async function enrichLeanListMedia(
    messages: ChatMessage[],
    resolve: (mediaRef: string) => Promise<string | null>,
    shouldPrefetch?: (message: ChatMessage) => boolean,
): Promise<ChatMessage[]> {
    const pending = messages.filter(
        (m) =>
            m.content_type === 'Media' &&
            !m.media_url &&
            m.media_ref &&
            (!shouldPrefetch || shouldPrefetch(m)),
    );
    if (pending.length === 0) {
        return messages;
    }

    const urlByRef = new Map<string, string>();
    await Promise.all(
        pending.map(async (message) => {
            const ref = message.media_ref!;
            if (urlByRef.has(ref)) {
                return;
            }
            const url = await resolve(ref);
            if (url) {
                urlByRef.set(ref, url);
            }
        }),
    );

    if (urlByRef.size === 0) {
        return messages;
    }

    return messages.map((message) => {
        if (message.media_url || !message.media_ref) {
            return message;
        }
        const url = urlByRef.get(message.media_ref);
        return url ? { ...message, media_url: url } : message;
    });
}

/** Optimistic local reaction patch before `.ChatReactionUpdated` arrives. */
export function buildOptimisticReactions(
    message: ChatMessage,
    emoji: string,
    remove: boolean,
): ChatReactionGroup[] {
    const previous = message.reactions ?? [];
    const mine = previous.find((row) => row.reacted)?.emoji;

    if (remove) {
        return previous
            .map((row) => {
                if (row.emoji !== emoji) {
                    return row.reacted ? { ...row, reacted: false } : row;
                }
                const count = Math.max(0, row.count - 1);
                return count === 0 ? null : { ...row, count, reacted: false };
            })
            .filter((row): row is ChatReactionGroup => row != null);
    }

    const clearedMine = previous.map((row) => {
        if (!row.reacted) {
            return row;
        }
        if (row.emoji === mine && mine !== emoji) {
            const count = Math.max(0, row.count - 1);
            return count === 0 ? null : { ...row, count, reacted: false };
        }
        return { ...row, reacted: false };
    }).filter((row): row is ChatReactionGroup => row != null);

    const existing = clearedMine.find((row) => row.emoji === emoji);
    if (existing) {
        return clearedMine.map((row) =>
            row.emoji === emoji ? { ...row, count: row.count + (row.reacted ? 0 : 1), reacted: true } : row,
        );
    }

    return [...clearedMine, { emoji, count: 1, reacted: true }];
}

export function matchesDeletedMessage(
    message: ChatMessage,
    payload: { message_id?: number | null; client_message_id?: string | null },
): boolean {
    if (payload.message_id != null && payload.message_id > 0 && message.id === payload.message_id) {
        return true;
    }

    if (
        payload.client_message_id &&
        message.client_message_id &&
        message.client_message_id === payload.client_message_id
    ) {
        return true;
    }

    return false;
}

/** Clear reply quotes that pointed at a deleted parent (contract 2.23.0). */
export function stripReplyToDeletedParent(
    messages: ChatMessage[],
    deleted: { message_id?: number | null; client_message_id?: string | null },
): ChatMessage[] {
    return messages.map((message) => {
        const replyId = message.reply_to?.id ?? message.reply_to_message_id ?? null;
        const parentGoneById =
            deleted.message_id != null &&
            deleted.message_id > 0 &&
            (replyId === deleted.message_id || message.reply_to_message_id === deleted.message_id);
        const parentGoneByClientId =
            Boolean(deleted.client_message_id) &&
            message.reply_to_client_message_id === deleted.client_message_id;

        if (!parentGoneById && !parentGoneByClientId) {
            return message;
        }

        return {
            ...message,
            reply_to: null,
            reply_to_message_id: null,
            reply_to_client_message_id: null,
        };
    });
}

/**
 * Apply a body/caption edit to matching rows and refresh reply quotes
 * that preview the edited parent (contract 3.10.0).
 */
export function applyMessageEditedToList(
    messages: ChatMessage[],
    edit: {
        message_id?: number | null;
        client_message_id?: string | null;
        body: string;
        edited_at?: string | null;
        edited_at_ms?: number;
    },
): ChatMessage[] {
    const editedAt =
        edit.edited_at ??
        (edit.edited_at_ms != null ? new Date(edit.edited_at_ms).toISOString() : new Date().toISOString());

    let changed = false;
    const next = messages.map((message) => {
        if (!matchesDeletedMessage(message, edit)) {
            return message;
        }
        changed = true;
        return {
            ...message,
            body: edit.body,
            edited_at: editedAt,
            is_edited: true,
        };
    });

    if (!changed) {
        return messages;
    }

    return next.map((message) => {
        if (!message.reply_to) {
            return message;
        }
        const parent = next.find(
            (row) =>
                (message.reply_to_message_id != null && row.id === message.reply_to_message_id) ||
                (message.reply_to?.id != null && message.reply_to.id > 0 && row.id === message.reply_to.id) ||
                (Boolean(message.reply_to_client_message_id) &&
                    row.client_message_id === message.reply_to_client_message_id),
        );
        if (!parent || parent.body === message.reply_to.body) {
            return message;
        }

        return {
            ...message,
            reply_to: {
                ...message.reply_to,
                body: parent.body,
            },
        };
    });
}
