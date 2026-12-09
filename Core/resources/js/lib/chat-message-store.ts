import Dexie, { type Table } from 'dexie';
import type { ChatMessage, ChatSession, ChatInboxItem } from '@/types/api';
import { ensureEphemeralStorageId } from '@/lib/chat-local-message';

export interface CachedSessionMeta {
    sessionId: number;
    partnerDisplayName: string | null;
    partnerVisibility: string | null;
    lastMessagePreview: string | null;
    lastMessageAt: string | null;
    unreadCount: number;
    productLine: string | null;
    status: string | null;
    updatedAt: string;
}

export interface SyncCursor {
    sessionId: number;
    oldestLoadedId: number | null;
    newestKnownId: number | null;
    lastSyncedAt: string;
    /** Cursor for Redis deleted-message sync (unix ms). */
    deletedSinceMs?: number | null;
    /** Cursor for Redis edited-message sync (unix ms). */
    editedSinceMs?: number | null;
}

export type OutboxStatus = 'pending' | 'failed';

export interface OutboxEntry {
    client_message_id: string;
    session_id: number;
    payload: string;
    retry_count: number;
    status: OutboxStatus;
    created_at: string;
    last_error: string | null;
}

export interface GameThemeState {
    sessionId: number;
    categoryCode: string;
    updatedAt: string;
}

const INBOX_SNAPSHOT_ID = 1;

export interface InboxSnapshot {
    snapshotId: number;
    items: ChatInboxItem[];
    updatedAt: string;
}

interface StoredMessage extends ChatMessage {
    session_id: number;
}

class ChatMessageDatabase extends Dexie {
    messages!: Table<StoredMessage, number>;
    sessions!: Table<CachedSessionMeta, number>;
    syncCursors!: Table<SyncCursor, number>;
    outbox!: Table<OutboxEntry, string>;
    gameThemes!: Table<GameThemeState, number>;
    inboxSnapshot!: Table<InboxSnapshot, number>;

    constructor() {
        super('nahsenas_chat');
        this.version(1).stores({
            messages: 'id, session_id, created_at, client_message_id',
            sessions: 'sessionId, lastMessageAt',
            syncCursors: 'sessionId',
            outbox: 'client_message_id, session_id, status',
        });
        this.version(2).stores({
            messages: 'id, session_id, created_at, client_message_id',
            sessions: 'sessionId, lastMessageAt',
            syncCursors: 'sessionId',
            outbox: 'client_message_id, session_id, status',
            gameThemes: 'sessionId, updatedAt',
        });
        this.version(3).stores({
            messages: 'id, session_id, created_at, client_message_id',
            sessions: 'sessionId, lastMessageAt',
            syncCursors: 'sessionId',
            outbox: 'client_message_id, session_id, status',
            gameThemes: 'sessionId, updatedAt',
            inboxSnapshot: 'snapshotId',
        });
        // v4: editedSinceMs on SyncCursor (schema-compatible; field is optional JSON).
        this.version(4).stores({
            messages: 'id, session_id, created_at, client_message_id',
            sessions: 'sessionId, lastMessageAt',
            syncCursors: 'sessionId',
            outbox: 'client_message_id, session_id, status',
            gameThemes: 'sessionId, updatedAt',
            inboxSnapshot: 'snapshotId',
        });
    }
}

const db = new ChatMessageDatabase();

export async function hydrateSessionMessages(sessionId: number): Promise<ChatMessage[]> {
    const rows = await db.messages.where('session_id').equals(sessionId).sortBy('created_at');
    return rows.map(stripCachedFields);
}

export async function upsertMessages(messages: ChatMessage[]): Promise<void> {
    const rows = messages
        .map((message) => toStoredMessage(message, message.session_id))
        .filter((row): row is StoredMessage => row != null);

    if (rows.length === 0) {
        return;
    }

    await db.messages.bulkPut(rows);
}

/** Write the full merged session list to IndexedDB (server rows + ephemeral inbound). */
function isUnpersistedLocalRow(message: ChatMessage): boolean {
    return (
        message.client_message_id != null
        && message.client_message_id.length > 0
        && (message.id == null || message.id <= 0)
    );
}

/** Apply the last-N server window on chat entry/reconnect without clobbering unpersisted locals. */
export async function syncEntryWindow(
    sessionId: number,
    serverWindow: ChatMessage[],
): Promise<void> {
    const serverRows: ChatMessage[] = [];

    for (const raw of serverWindow) {
        const message = ensureEphemeralStorageId(raw);
        if (message.id == null || message.id <= 0) {
            continue;
        }

        serverRows.push({ ...message, session_id: sessionId });
    }

    if (serverRows.length === 0) {
        return;
    }

    const toPut: ChatMessage[] = [];

    for (const row of serverRows) {
        if (row.client_message_id) {
            const existing = await db.messages
                .where('client_message_id')
                .equals(row.client_message_id)
                .toArray();

            if (existing.some(isUnpersistedLocalRow)) {
                await rebindMessageByClientId(sessionId, row.client_message_id, row);
                continue;
            }
        }

        toPut.push(row);
    }

    if (toPut.length > 0) {
        await db.messages.bulkPut(toPut);
    }

    const serverIds = serverRows.map((row) => row.id);
    const cursor = await getSyncCursor(sessionId);
    await setSyncCursor(
        sessionId,
        cursor?.oldestLoadedId != null
            ? Math.min(cursor.oldestLoadedId, Math.min(...serverIds))
            : Math.min(...serverIds),
        Math.max(...serverIds),
    );
}

export async function syncSessionMessages(
    sessionId: number,
    messages: ChatMessage[],
): Promise<void> {
    const byClientId = new Map<string, ChatMessage>();
    const withoutClientId: ChatMessage[] = [];

    for (const raw of messages) {
        const message = ensureEphemeralStorageId(raw);
        if (message.id == null) {
            continue;
        }

        const row: ChatMessage = { ...message, session_id: sessionId };

        if (message.client_message_id) {
            const existing = byClientId.get(message.client_message_id);
            if (!existing || (row.id > 0 && existing.id <= 0)) {
                byClientId.set(message.client_message_id, row);
            }
            continue;
        }

        if (row.id > 0) {
            withoutClientId.push(row);
        }
    }

    const rows = [...byClientId.values(), ...withoutClientId];
    if (rows.length === 0) {
        return;
    }

    for (const row of rows) {
        if (row.id > 0 && row.client_message_id) {
            const stale = await db.messages
                .where('client_message_id')
                .equals(row.client_message_id)
                .filter((stored) => stored.id <= 0)
                .toArray();

            if (stale.length > 0) {
                await db.messages.bulkDelete(stale.map((stored) => stored.id));
            }
        }
    }

    const persistable = rows.filter(isPersistableMessage);
    if (persistable.length === 0) {
        return;
    }

    await db.messages.bulkPut(persistable);

    const serverIds = rows.filter((row) => row.id > 0).map((row) => row.id);
    if (serverIds.length === 0) {
        return;
    }

    const cursor = await getSyncCursor(sessionId);
    await setSyncCursor(
        sessionId,
        cursor?.oldestLoadedId != null
            ? Math.min(cursor.oldestLoadedId, Math.min(...serverIds))
            : Math.min(...serverIds),
        Math.max(...serverIds),
    );
    await pruneSession(sessionId);
}

export async function rebindMessageByClientId(
    sessionId: number,
    clientMessageId: string,
    message: ChatMessage,
): Promise<void> {
    const existing = await db.messages
        .where('client_message_id')
        .equals(clientMessageId)
        .toArray();

    const tempIds = existing
        .filter((row) => row.id <= 0)
        .map((row) => row.id);

    const deleteIds = [
        ...new Set([
            ...existing.map((row) => row.id),
            ...tempIds,
        ]),
    ].filter((id) => id !== message.id);

    if (deleteIds.length > 0) {
        await db.messages.bulkDelete(deleteIds);
    }

    const stored = ensureEphemeralStorageId({
        ...message,
        session_id: sessionId,
    });
    if (!isPersistableMessage(stored)) {
        return;
    }

    await db.messages.put(stored);

    if (message.id > 0) {
        const cursor = await getSyncCursor(sessionId);
        const newestKnownId =
            cursor?.newestKnownId != null
                ? Math.max(cursor.newestKnownId, message.id)
                : message.id;
        const oldestLoadedId =
            cursor?.oldestLoadedId != null
                ? Math.min(cursor.oldestLoadedId, message.id)
                : message.id;

        await setSyncCursor(sessionId, oldestLoadedId, newestKnownId);
        await pruneSession(sessionId);
    }
}

export async function upsertSessionMeta(session: ChatSession): Promise<void> {
    await db.sessions.put({
        sessionId: session.id,
        partnerDisplayName: session.partner?.display_name ?? null,
        partnerVisibility: session.partner?.visibility ?? null,
        lastMessagePreview: null,
        lastMessageAt: session.last_message_at ?? null,
        unreadCount: 0,
        productLine: session.product_line ?? null,
        status: session.status ?? null,
        updatedAt: new Date().toISOString(),
    });
}

export async function upsertInboxItems(items: ChatInboxItem[]): Promise<void> {
    await Promise.all(
        items.map((item) =>
            db.sessions.put({
                sessionId: item.session_id,
                partnerDisplayName: item.partner?.display_name ?? null,
                partnerVisibility: item.partner?.visibility ?? null,
                lastMessagePreview: item.last_message_preview ?? null,
                lastMessageAt: item.last_message_at ?? null,
                unreadCount: item.unread_count ?? 0,
                productLine: item.product_line ?? null,
                status: item.status ?? (item.is_active ? 'Active' : null),
                updatedAt: new Date().toISOString(),
            }),
        ),
    );
    await saveInboxSnapshot(items);
}

function sortInboxItems(items: ChatInboxItem[]): ChatInboxItem[] {
    return [...items].sort((a, b) => {
        if (!!a.is_pinned !== !!b.is_pinned) {
            return a.is_pinned ? -1 : 1;
        }
        const at = a.last_message_at ? Date.parse(a.last_message_at) : 0;
        const bt = b.last_message_at ? Date.parse(b.last_message_at) : 0;
        return bt - at;
    });
}

export async function saveInboxSnapshot(items: ChatInboxItem[]): Promise<void> {
    await db.inboxSnapshot.put({
        snapshotId: INBOX_SNAPSHOT_ID,
        items: sortInboxItems(items),
        updatedAt: new Date().toISOString(),
    });
}

export async function loadInboxSnapshot(): Promise<ChatInboxItem[]> {
    const row = await db.inboxSnapshot.get(INBOX_SNAPSHOT_ID);
    return row?.items ?? [];
}

export async function upsertInboxSnapshotItem(item: ChatInboxItem): Promise<void> {
    const existing = await loadInboxSnapshot();
    const has = existing.some((row) => row.session_id === item.session_id);
    const next = has
        ? existing.map((row) => (row.session_id === item.session_id ? { ...row, ...item } : row))
        : [item, ...existing];
    await saveInboxSnapshot(next);
}

export async function hydrateSessionList(): Promise<CachedSessionMeta[]> {
    return db.sessions.orderBy('lastMessageAt').reverse().toArray();
}

export async function getSyncCursor(sessionId: number): Promise<SyncCursor | undefined> {
    return db.syncCursors.get(sessionId);
}

export async function setSyncCursor(
    sessionId: number,
    oldestLoadedId: number | null,
    newestKnownId: number | null,
): Promise<void> {
    const existing = await db.syncCursors.get(sessionId);
    await db.syncCursors.put({
        sessionId,
        oldestLoadedId,
        newestKnownId,
        lastSyncedAt: new Date().toISOString(),
        deletedSinceMs: existing?.deletedSinceMs ?? null,
        editedSinceMs: existing?.editedSinceMs ?? null,
    });
}

export async function getDeletedSinceMs(sessionId: number): Promise<number> {
    const cursor = await getSyncCursor(sessionId);
    return cursor?.deletedSinceMs ?? 0;
}

export async function setDeletedSinceMs(sessionId: number, deletedSinceMs: number): Promise<void> {
    const existing = await getSyncCursor(sessionId);
    await db.syncCursors.put({
        sessionId,
        oldestLoadedId: existing?.oldestLoadedId ?? null,
        newestKnownId: existing?.newestKnownId ?? null,
        lastSyncedAt: existing?.lastSyncedAt ?? new Date().toISOString(),
        deletedSinceMs,
        editedSinceMs: existing?.editedSinceMs ?? null,
    });
}

export async function getEditedSinceMs(sessionId: number): Promise<number> {
    const cursor = await getSyncCursor(sessionId);
    return cursor?.editedSinceMs ?? 0;
}

export async function setEditedSinceMs(sessionId: number, editedSinceMs: number): Promise<void> {
    const existing = await getSyncCursor(sessionId);
    await db.syncCursors.put({
        sessionId,
        oldestLoadedId: existing?.oldestLoadedId ?? null,
        newestKnownId: existing?.newestKnownId ?? null,
        lastSyncedAt: existing?.lastSyncedAt ?? new Date().toISOString(),
        deletedSinceMs: existing?.deletedSinceMs ?? null,
        editedSinceMs,
    });
}

export type DeletedMessageRef = {
    message_id?: number | null;
    client_message_id?: string | null;
};

/**
 * Remove messages from IndexedDB by server id and/or client_message_id.
 * Also strips reply_to from remaining rows that pointed at a removed parent.
 */
export async function removeDeletedMessages(
    sessionId: number,
    deletions: DeletedMessageRef[],
): Promise<void> {
    if (deletions.length === 0) {
        return;
    }

    const ids = new Set<number>();
    const clientIds = new Set<string>();

    for (const deletion of deletions) {
        if (deletion.message_id != null && deletion.message_id > 0) {
            ids.add(deletion.message_id);
        }
        if (deletion.client_message_id) {
            clientIds.add(deletion.client_message_id);
        }
    }

    for (const clientId of clientIds) {
        const rows = await db.messages.where('client_message_id').equals(clientId).toArray();
        for (const row of rows) {
            if (row.session_id === sessionId) {
                ids.add(row.id);
            }
        }
        await removeOutbox(clientId);
    }

    if (ids.size > 0) {
        await db.messages.bulkDelete([...ids]);
    }

    const remaining = await db.messages.where('session_id').equals(sessionId).toArray();
    const toPatch: StoredMessage[] = [];

    for (const row of remaining) {
        const replyId = row.reply_to?.id ?? row.reply_to_message_id ?? null;
        const replyClientId =
            row.reply_to && 'client_message_id' in row.reply_to
                ? (row.reply_to as { client_message_id?: string }).client_message_id
                : undefined;

        const parentGone =
            (replyId != null && ids.has(replyId)) ||
            (replyClientId != null && clientIds.has(replyClientId));

        if (parentGone && (row.reply_to || row.reply_to_message_id)) {
            toPatch.push({
                ...row,
                reply_to: null,
                reply_to_message_id: null,
            });
        }
    }

    if (toPatch.length > 0) {
        await db.messages.bulkPut(toPatch);
    }
}

export async function pruneSession(sessionId: number, keepLastN = 500): Promise<void> {
    const rows = await db.messages
        .where('session_id')
        .equals(sessionId)
        .and((m) => m.id > 0)
        .reverse()
        .sortBy('id');

    if (rows.length <= keepLastN) {
        return;
    }

    const toDelete = rows.slice(keepLastN).map((m) => m.id);
    await db.messages.bulkDelete(toDelete);
}

export async function writeOutbox(entry: Omit<OutboxEntry, 'retry_count' | 'created_at'> & { retry_count?: number }): Promise<void> {
    await db.outbox.put({
        ...entry,
        retry_count: entry.retry_count ?? 0,
        created_at: new Date().toISOString(),
    });
}

export async function removeOutbox(clientMessageId: string): Promise<void> {
    await db.outbox.delete(clientMessageId);
}

export async function markOutboxFailed(clientMessageId: string, error?: string | null): Promise<void> {
    const row = await db.outbox.get(clientMessageId);
    if (!row) {
        return;
    }
    await db.outbox.put({
        ...row,
        status: 'failed',
        last_error: error ?? null,
        retry_count: row.retry_count + 1,
    });
}

export async function incrementOutboxRetry(clientMessageId: string): Promise<void> {
    const row = await db.outbox.get(clientMessageId);
    if (!row) {
        return;
    }
    await db.outbox.put({
        ...row,
        retry_count: row.retry_count + 1,
        status: 'pending',
    });
}

export async function listOutboxForSession(sessionId: number): Promise<OutboxEntry[]> {
    return db.outbox.where('session_id').equals(sessionId).toArray();
}

export async function listPendingOutbox(): Promise<OutboxEntry[]> {
    return db.outbox.where('status').equals('pending').toArray();
}

export async function clearSessionCache(sessionId: number): Promise<void> {
    await db.messages.where('session_id').equals(sessionId).delete();
    await db.syncCursors.delete(sessionId);
    await db.gameThemes.delete(sessionId);
}

export async function getGameTheme(sessionId: number): Promise<GameThemeState | undefined> {
    return db.gameThemes.get(sessionId);
}

export async function setGameTheme(theme: GameThemeState): Promise<void> {
    await db.gameThemes.put(theme);
}

export async function clearGameTheme(sessionId: number): Promise<void> {
    await db.gameThemes.delete(sessionId);
}

/** Test helper — reset local DB. */
export async function resetChatMessageStore(): Promise<void> {
    await Promise.all([
        db.messages.clear(),
        db.sessions.clear(),
        db.syncCursors.clear(),
        db.outbox.clear(),
        db.gameThemes.clear(),
        db.inboxSnapshot.clear(),
    ]);
}

function stripCachedFields(message: StoredMessage): ChatMessage {
    return message;
}

function isPersistableMessage(message: ChatMessage): boolean {
    return message.id != null;
}

function toStoredMessage(message: ChatMessage, sessionId: number): StoredMessage | null {
    const row = ensureEphemeralStorageId({ ...message, session_id: sessionId });
    if (!isPersistableMessage(row)) {
        return null;
    }

    return row as StoredMessage;
}
