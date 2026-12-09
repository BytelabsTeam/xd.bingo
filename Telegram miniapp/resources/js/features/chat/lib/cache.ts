import type { ChatInboxItem, ChatMessage, ChatSession } from '../types';
import { getTelegramViewerId } from '@/platform/lib/viewerId';

// Client-side persistence so threads open instantly from localStorage and the
// server only fills the gap (after_id) — reducing load for a high-scale messenger.
//
// All keys are scoped by Telegram user id. Legacy unscoped keys
// (`nahsenas_chat_inbox`, `nahsenas_chat_msgs_*`, …) are never read or written.

const ROOT = 'nahsenas_chat';

function scopedPrefix(): string | null {
    const userId = getTelegramViewerId();
    if (!userId) {
        return null;
    }
    return `${ROOT}:${userId}:`;
}

function msgKey(sessionId: number): string | null {
    const prefix = scopedPrefix();
    return prefix ? `${prefix}msgs_${sessionId}` : null;
}

function deletedSinceKey(sessionId: number): string | null {
    const prefix = scopedPrefix();
    return prefix ? `${prefix}deleted_since_${sessionId}` : null;
}

function editedSinceKey(sessionId: number): string | null {
    const prefix = scopedPrefix();
    return prefix ? `${prefix}edited_since_${sessionId}` : null;
}

function sessionKey(sessionId: number): string | null {
    const prefix = scopedPrefix();
    return prefix ? `${prefix}session_${sessionId}` : null;
}

function inboxKey(): string | null {
    const prefix = scopedPrefix();
    return prefix ? `${prefix}inbox` : null;
}

function viewerKey(): string | null {
    const prefix = scopedPrefix();
    return prefix ? `${prefix}viewer_id` : null;
}

function partnerMetaKey(): string | null {
    const prefix = scopedPrefix();
    return prefix ? `${prefix}partner_meta` : null;
}

const MAX_CACHED_PER_SESSION = 80;

function safeGet(key: string | null): string | null {
    if (!key) {
        return null;
    }
    try {
        return localStorage.getItem(key);
    } catch {
        return null;
    }
}

function safeSet(key: string | null, value: string): void {
    if (!key) {
        return;
    }
    try {
        localStorage.setItem(key, value);
    } catch {
        // storage full / unavailable — non-fatal
    }
}

export function loadCachedMessages(sessionId: number): ChatMessage[] {
    const raw = safeGet(msgKey(sessionId));
    if (!raw) {
        return [];
    }
    try {
        const parsed = JSON.parse(raw) as ChatMessage[];
        // never persist optimistic locals across reloads
        return Array.isArray(parsed) ? parsed.filter((m) => !m._local && m.id != null && m.id > 0) : [];
    } catch {
        return [];
    }
}

export function saveCachedMessages(sessionId: number, messages: ChatMessage[]): void {
    const persistable = messages
        .filter((m) => !m._local && m.id != null && m.id > 0)
        .slice(-MAX_CACHED_PER_SESSION);
    safeSet(msgKey(sessionId), JSON.stringify(persistable));
}

/** Exclusive lower bound (unix ms) for `client-fetch-deleted-messages` (contract 2.23.0). */
export function loadDeletedSinceMs(sessionId: number): number {
    const raw = safeGet(deletedSinceKey(sessionId));
    if (!raw) {
        return 0;
    }
    const n = Number(raw);
    return Number.isFinite(n) && n >= 0 ? n : 0;
}

export function saveDeletedSinceMs(sessionId: number, deletedSinceMs: number): void {
    if (!Number.isFinite(deletedSinceMs) || deletedSinceMs < 0) {
        return;
    }
    safeSet(deletedSinceKey(sessionId), String(Math.floor(deletedSinceMs)));
}

/** Exclusive lower bound (unix ms) for `client-fetch-edited-messages` (contract 3.10.0). */
export function loadEditedSinceMs(sessionId: number): number {
    const raw = safeGet(editedSinceKey(sessionId));
    if (!raw) {
        return 0;
    }
    const n = Number(raw);
    return Number.isFinite(n) && n >= 0 ? n : 0;
}

export function saveEditedSinceMs(sessionId: number, editedSinceMs: number): void {
    if (!Number.isFinite(editedSinceMs) || editedSinceMs < 0) {
        return;
    }
    safeSet(editedSinceKey(sessionId), String(Math.floor(editedSinceMs)));
}

/**
 * After `.ChatMessagePersisted`, ensure the numeric server id is written for the
 * row keyed by `client_message_id` (create or update in the local message cache).
 */
export function rebindCachedMessageId(
    sessionId: number,
    clientMessageId: string,
    message: ChatMessage,
): void {
    if (!clientMessageId || message.id == null || message.id <= 0) {
        return;
    }
    const existing = loadCachedMessages(sessionId);
    const without = existing.filter(
        (m) => m.client_message_id !== clientMessageId && m.id !== message.id,
    );
    const row: ChatMessage = {
        ...message,
        id: message.id,
        client_message_id: clientMessageId,
        _local: false,
        _sendState: 'sent',
    };
    saveCachedMessages(sessionId, [...without, row]);
}

export function loadCachedInbox(): ChatInboxItem[] {
    const raw = safeGet(inboxKey());
    if (!raw) {
        return [];
    }
    try {
        const parsed = JSON.parse(raw) as ChatInboxItem[];
        return Array.isArray(parsed) ? parsed : [];
    } catch {
        return [];
    }
}

export function saveCachedInbox(items: ChatInboxItem[]): void {
    safeSet(inboxKey(), JSON.stringify(items.slice(0, 60)));
}

export function loadCachedSession(sessionId: number): ChatSession | null {
    const raw = safeGet(sessionKey(sessionId));
    if (!raw) {
        return null;
    }
    try {
        return JSON.parse(raw) as ChatSession;
    } catch {
        return null;
    }
}

export function saveCachedSession(session: ChatSession): void {
    safeSet(sessionKey(session.id), JSON.stringify(session));
}

// Partner display meta (gender + photo) learned from chat payloads or the
// profile endpoint — cached so lean updates and cold opens still render
// proper avatars across the inbox and thread header.
export interface PartnerMeta {
    gender?: string | null;
    avatar_url?: string | null;
}

function loadPartnerMetaMap(): Record<number, PartnerMeta> {
    const raw = safeGet(partnerMetaKey());
    if (!raw) {
        return {};
    }
    try {
        const parsed = JSON.parse(raw) as Record<number, PartnerMeta>;
        return parsed && typeof parsed === 'object' ? parsed : {};
    } catch {
        return {};
    }
}

export function loadPartnerMeta(userId: number): PartnerMeta | null {
    return loadPartnerMetaMap()[userId] ?? null;
}

export function savePartnerMeta(userId: number, meta: PartnerMeta): void {
    if (!userId) {
        return;
    }
    const map = loadPartnerMetaMap();
    const previous = map[userId] ?? {};
    // Never clobber a known photo/gender with null from a lean profile response.
    map[userId] = {
        ...previous,
        ...meta,
        avatar_url: meta.avatar_url ?? previous.avatar_url ?? null,
        gender: meta.gender ?? previous.gender ?? null,
    };
    safeSet(partnerMetaKey(), JSON.stringify(map));
}

// The viewer's own Core user id, persisted so "mine vs theirs" message sidedness
// survives a reload before realtime/profile re-resolves it.
export function loadCachedViewerId(): number | null {
    const raw = safeGet(viewerKey());
    if (!raw) {
        return null;
    }
    const id = Number(raw);
    return Number.isFinite(id) && id > 0 ? id : null;
}

export function saveCachedViewerId(id: number): void {
    safeSet(viewerKey(), String(id));
}

/** Remove only the current Telegram user's chat cache keys. */
export function clearChatCache(): void {
    const prefix = scopedPrefix();
    if (!prefix) {
        return;
    }
    try {
        const toRemove: string[] = [];
        for (let i = 0; i < localStorage.length; i += 1) {
            const key = localStorage.key(i);
            if (key && key.startsWith(prefix)) {
                toRemove.push(key);
            }
        }
        toRemove.forEach((key) => localStorage.removeItem(key));
    } catch {
        // ignore
    }
}

export interface ChatCacheKeyDebugEntry {
    key: string;
    bytes: number;
    preview: string;
}

/** Debug-only: list localStorage keys for the current Telegram viewer's chat cache. */
export function debugListChatCacheKeys(): ChatCacheKeyDebugEntry[] {
    const prefix = scopedPrefix();
    if (!prefix) {
        return [];
    }

    const entries: ChatCacheKeyDebugEntry[] = [];
    try {
        for (let i = 0; i < localStorage.length; i += 1) {
            const key = localStorage.key(i);
            if (!key || !key.startsWith(prefix)) {
                continue;
            }
            const raw = localStorage.getItem(key) ?? '';
            entries.push({
                key: key.slice(prefix.length),
                bytes: raw.length,
                preview: raw.length > 120 ? `${raw.slice(0, 120)}…` : raw,
            });
        }
    } catch {
        // ignore
    }
    return entries;
}
