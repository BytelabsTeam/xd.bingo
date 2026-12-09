import { create } from 'zustand';
import type {
    ChatInboxItem,
    ChatMessage,
    ChatMessagePersistedPayload,
    ChatReactionGroup,
    ChatSession,
    MessageReadState,
    PartnerPresence,
    RealtimeConnectionState,
} from '../types';
import {
    loadCachedInbox,
    loadCachedMessages,
    loadCachedSession,
    loadCachedViewerId,
    rebindCachedMessageId,
    saveCachedInbox,
    saveCachedMessages,
    saveCachedSession,
    saveCachedViewerId,
} from '../lib/cache';
import {
    enrichReplies,
    ENTRY_MESSAGE_WINDOW,
    hasServerId,
    matchesDeletedMessage,
    mergeMessagesById,
    rebindPersistedMessage,
    stripReplyToDeletedParent,
    applyMessageEditedToList,
    trimToEntryWindow,
} from '../lib/messages';
import { mergeChatPartners, mergeInboxPartnerFields } from '../lib/partnerMerge';
import { normalizeDirectChatGate } from '../lib/directChatGate';

export interface ChatReadReceiptPayload {
    reader_user_id: number;
    last_read_message_id: number;
    partner_last_read_message_id: number;
}

export interface ChatReactionUpdatedPayload {
    message_id: number;
    actor_user_id: number;
    action: 'set' | 'remove';
    emoji?: string;
    reactions?: ChatReactionGroup[];
    last_message_reactions_summary?: ChatReactionGroup[];
}

interface ChatState {
    currentUserId: number | null;
    connection: RealtimeConnectionState;
    hasEverConnected: boolean;
    realtimeStartFailed: boolean;
    inbox: ChatInboxItem[];
    inboxLoaded: boolean;
    inboxFetching: boolean;
    sessions: Record<number, ChatSession>;
    messages: Record<number, ChatMessage[]>;
    /** sessionId → partner is typing */
    typingBySession: Record<number, boolean>;
    /** partner userId → presence */
    presenceByUserId: Record<number, PartnerPresence>;
    entrySyncing: Record<number, boolean>;

    setCurrentUserId: (id: number | null) => void;
    setConnection: (state: RealtimeConnectionState) => void;
    setRealtimeStartFailed: (failed: boolean) => void;
    setTyping: (sessionId: number, isTyping: boolean) => void;
    setPartnerPresence: (userId: number, presence: PartnerPresence) => void;
    setEntrySyncing: (sessionId: number, syncing: boolean) => void;

    hydrateInbox: () => void;
    setInbox: (items: ChatInboxItem[]) => void;
    setInboxFetching: (fetching: boolean) => void;
    upsertInboxItem: (item: ChatInboxItem) => void;
    removeInboxItem: (sessionId: number) => void;
    clearSessionLocalState: (sessionId: number) => void;
    clearInboxUnread: (sessionId: number) => void;
    releaseLocallyReadSession: (sessionId: number) => void;

    setSession: (session: ChatSession) => void;
    hydrateSession: (sessionId: number) => void;

    hydrateMessages: (sessionId: number) => ChatMessage[];
    /** In-memory only: keep newest entry window + ephemerals (does not rewrite cache). */
    trimMessagesToEntryWindow: (sessionId: number, maxServerCount?: number) => ChatMessage[];
    setMessages: (sessionId: number, messages: ChatMessage[]) => void;
    mergeMessages: (sessionId: number, incoming: ChatMessage[]) => void;
    mergeMediaUrls: (sessionId: number, urlMap: Record<string, { media_url?: string | null; thumbnail_url?: string | null }>) => void;
    removeMessage: (sessionId: number, predicate: (m: ChatMessage) => boolean) => void;
    applyMessageDeleted: (
        sessionId: number,
        payload: { message_id?: number | null; client_message_id?: string | null },
    ) => void;
    applyMessageEdited: (
        sessionId: number,
        edit: {
            message_id?: number | null;
            client_message_id?: string | null;
            body: string;
            edited_at?: string | null;
            edited_at_ms?: number;
        },
    ) => void;
    patchMessage: (sessionId: number, messageId: number, patch: Partial<ChatMessage>) => void;
    patchMessageByClientId: (sessionId: number, clientMessageId: string, patch: Partial<ChatMessage>) => void;
    patchOptimisticFailure: (sessionId: number, clientMessageId: string) => void;
    patchOptimisticPending: (sessionId: number, clientMessageId: string) => void;
    patchOptimisticSent: (sessionId: number, clientMessageId: string) => void;
    rebindPersisted: (payload: ChatMessagePersistedPayload) => boolean;

    applyReadReceipt: (sessionId: number, payload: ChatReadReceiptPayload) => void;
    applyReaction: (sessionId: number, payload: ChatReactionUpdatedPayload) => void;
}

function persist(sessionId: number, messages: ChatMessage[]): void {
    saveCachedMessages(sessionId, messages);
}

/** Newest persisted message in the thread (by server id). */
function newestServerMessage(messages: ChatMessage[]): ChatMessage | null {
    let best: ChatMessage | null = null;
    for (const message of messages) {
        if (!hasServerId(message)) {
            continue;
        }
        if (!best || (message.id as number) > (best.id as number)) {
            best = message;
        }
    }
    return best;
}

function filterByHistoryCutoff(sessionId: number, messages: ChatMessage[], inbox: ChatInboxItem[]): ChatMessage[] {
    const cutoff = inbox.find((row) => row.session_id === sessionId)?.history_cleared_before_message_id;
    if (cutoff == null || cutoff <= 0) {
        return messages;
    }
    return messages.filter((m) => m.id == null || m.id <= 0 || m.id > cutoff);
}

function editTargetsInboxLastMessage(
    inboxRow: ChatInboxItem | undefined,
    messages: ChatMessage[],
    edit: {
        message_id?: number | null;
        client_message_id?: string | null;
    },
): boolean {
    if (!inboxRow) {
        return false;
    }

    const editId = edit.message_id != null && edit.message_id > 0 ? Number(edit.message_id) : null;
    const rowLastId =
        inboxRow.last_message_id != null && inboxRow.last_message_id > 0
            ? Number(inboxRow.last_message_id)
            : null;

    if (editId != null && rowLastId != null && editId === rowLastId) {
        return true;
    }

    const newest = newestServerMessage(messages);
    if (!newest) {
        return false;
    }

    if (editId != null && Number(newest.id) === editId) {
        return true;
    }

    if (
        edit.client_message_id &&
        newest.client_message_id &&
        newest.client_message_id === edit.client_message_id
    ) {
        return true;
    }

    return false;
}

function sortInbox(items: ChatInboxItem[]): ChatInboxItem[] {
    return [...items].sort((a, b) => {
        if (!!a.is_pinned !== !!b.is_pinned) {
            return a.is_pinned ? -1 : 1;
        }
        const at = a.last_message_at ? Date.parse(a.last_message_at) : 0;
        const bt = b.last_message_at ? Date.parse(b.last_message_at) : 0;
        return bt - at;
    });
}

/** Sessions the user opened/read locally; stale server inbox must not resurrect badges. */
const locallyReadSessions = new Set<number>();

function truthyFlag(value: unknown): boolean {
    return value === true || value === 1 || value === '1' || value === 'true';
}

/** Normalize Core inbox `matched_via_like` / `unmatched` (top-level or session metadata). */
function normalizeInboxMatchFlag(item: ChatInboxItem): ChatInboxItem {
    const raw = item as ChatInboxItem & {
        metadata?: {
            matched_via_like?: unknown;
            unmatched_at?: string | null;
        };
    };
    const unmatchedAt = item.unmatched_at ?? raw.metadata?.unmatched_at ?? null;
    return {
        ...item,
        matched_via_like: truthyFlag(item.matched_via_like) || truthyFlag(raw.metadata?.matched_via_like),
        unmatched: truthyFlag(item.unmatched) || Boolean(unmatchedAt),
        unmatched_at: unmatchedAt,
    };
}

function applyLocalReadGuard(item: ChatInboxItem): ChatInboxItem {
    if (locallyReadSessions.has(item.session_id) && (item.unread_count ?? 0) > 0) {
        return { ...item, unread_count: 0 };
    }
    return item;
}

function noteServerUnreadCount(sessionId: number, unreadCount?: number): void {
    if (unreadCount === 0) {
        locallyReadSessions.delete(sessionId);
    }
}

/** Test helper — reset module-level read tracking between specs. */
export function resetLocallyReadSessionsForTests(): void {
    locallyReadSessions.clear();
}

export const useChatStore = create<ChatState>((set, get) => ({
    currentUserId: loadCachedViewerId(),
    connection: 'disconnected',
    hasEverConnected: false,
    realtimeStartFailed: false,
    inbox: [],
    inboxLoaded: false,
    inboxFetching: false,
    sessions: {},
    messages: {},
    typingBySession: {},
    presenceByUserId: {},
    entrySyncing: {},

    setCurrentUserId: (id) => {
        if (id != null && id > 0) {
            saveCachedViewerId(id);
        }
        set({ currentUserId: id });
    },
    setConnection: (state) =>
        set((s) =>
            state === 'connected'
                ? { connection: state, hasEverConnected: true, realtimeStartFailed: false }
                : { connection: state, hasEverConnected: s.hasEverConnected },
        ),
    setRealtimeStartFailed: (failed) => set({ realtimeStartFailed: failed }),
    setTyping: (sessionId, isTyping) =>
        set((s) => ({ typingBySession: { ...s.typingBySession, [sessionId]: isTyping } })),
    setPartnerPresence: (userId, presence) =>
        set((s) => ({ presenceByUserId: { ...s.presenceByUserId, [userId]: presence } })),
    setEntrySyncing: (sessionId, syncing) =>
        set((s) => ({ entrySyncing: { ...s.entrySyncing, [sessionId]: syncing } })),

    hydrateInbox: () => {
        const cached = loadCachedInbox();
        if (cached.length > 0) {
            set({ inbox: sortInbox(cached.map(applyLocalReadGuard)), inboxLoaded: true });
        }
    },

    setInbox: (items) => {
        const previousBySession = new Map(get().inbox.map((row) => [row.session_id, row]));
        const merged = items.map((row) => {
            const guarded = applyLocalReadGuard(normalizeInboxMatchFlag(row));
            return mergeInboxPartnerFields(previousBySession.get(guarded.session_id), guarded);
        });
        const sorted = sortInbox(merged);
        saveCachedInbox(sorted);
        set({ inbox: sorted, inboxLoaded: true, inboxFetching: false });
    },

    setInboxFetching: (fetching) => set({ inboxFetching: fetching }),

    upsertInboxItem: (item) => {
        const normalized = normalizeInboxMatchFlag(item);
        noteServerUnreadCount(normalized.session_id, normalized.unread_count);
        const guarded = applyLocalReadGuard(normalized);
        const existing = get().inbox;
        const has = existing.some((row) => row.session_id === guarded.session_id);
        const next = has
            ? existing.map((row) =>
                  row.session_id === guarded.session_id
                      ? mergeInboxPartnerFields(row, guarded)
                      : row,
              )
            : [mergeInboxPartnerFields(undefined, guarded), ...existing];
        const sorted = sortInbox(next);
        saveCachedInbox(sorted);
        set({ inbox: sorted });

        const partnerId = guarded.partner?.id;
        if (partnerId && guarded.partner?.presence) {
            get().setPartnerPresence(partnerId, guarded.partner.presence);
        }
    },

    removeInboxItem: (sessionId) => {
        const next = get().inbox.filter((row) => row.session_id !== sessionId);
        saveCachedInbox(next);
        set({ inbox: next });
    },

    clearSessionLocalState: (sessionId) => {
        saveCachedMessages(sessionId, []);
        set((s) => {
            const messages = { ...s.messages };
            delete messages[sessionId];
            const sessions = { ...s.sessions };
            delete sessions[sessionId];
            return { messages, sessions };
        });
    },

    clearInboxUnread: (sessionId) => {
        locallyReadSessions.add(sessionId);
        const existing = get().inbox.find((row) => row.session_id === sessionId);
        if (existing && (existing.unread_count ?? 0) > 0) {
            const next = get().inbox.map((row) =>
                row.session_id === sessionId ? { ...row, unread_count: 0 } : row,
            );
            const sorted = sortInbox(next);
            saveCachedInbox(sorted);
            set({ inbox: sorted });
        } else if (!existing) {
            get().upsertInboxItem({ session_id: sessionId, unread_count: 0 });
        }
    },

    releaseLocallyReadSession: (sessionId) => {
        locallyReadSessions.delete(sessionId);
    },

    setSession: (session) => {
        const previous = get().sessions[session.id];
        const raw = session as ChatSession & {
            metadata?: { matched_via_like?: unknown; unmatched_at?: string | null };
            direct_chat_gate?: unknown;
        };
        const unmatchedAt = session.unmatched_at ?? raw.metadata?.unmatched_at ?? previous?.unmatched_at ?? null;
        const gateFromPayload = 'direct_chat_gate' in session || 'direct_chat_gate' in raw
            ? normalizeDirectChatGate(session.direct_chat_gate ?? raw.direct_chat_gate)
            : undefined;
        const normalized = {
            ...session,
            matched_via_like:
                truthyFlag(session.matched_via_like) || truthyFlag(raw.metadata?.matched_via_like),
            unmatched: truthyFlag(session.unmatched) || Boolean(unmatchedAt) || truthyFlag(previous?.unmatched),
            unmatched_at: unmatchedAt,
            partner: mergeChatPartners(previous?.partner, session.partner) ?? session.partner,
            // Core's session payload carries no block fields, so a plain
            // GET /sessions/{id} must not erase a locally known block.
            block_status: session.block_status ?? previous?.block_status,
            // Preserve prior gate when a partial patch omits the field.
            direct_chat_gate: gateFromPayload !== undefined
                ? gateFromPayload
                : (previous?.direct_chat_gate ?? null),
        };
        saveCachedSession(normalized);
        set((s) => ({ sessions: { ...s.sessions, [normalized.id]: normalized } }));
        if (normalized.matched_via_like || normalized.unmatched) {
            get().upsertInboxItem({
                session_id: normalized.id,
                matched_via_like: normalized.matched_via_like,
                unmatched: normalized.unmatched,
                unmatched_at: normalized.unmatched_at,
            });
        }
        const partnerId = normalized.partner?.id;
        if (partnerId && normalized.partner?.presence) {
            get().setPartnerPresence(partnerId, normalized.partner.presence);
        }
    },

    hydrateSession: (sessionId) => {
        if (get().sessions[sessionId]) {
            return;
        }
        const cached = loadCachedSession(sessionId);
        if (cached) {
            set((s) => ({ sessions: { ...s.sessions, [sessionId]: cached } }));
        }
    },

    hydrateMessages: (sessionId) => {
        const current = get().messages[sessionId];
        if (current && current.length > 0) {
            return filterByHistoryCutoff(sessionId, current, get().inbox);
        }
        const cached = filterByHistoryCutoff(
            sessionId,
            trimToEntryWindow(loadCachedMessages(sessionId), ENTRY_MESSAGE_WINDOW),
            get().inbox,
        );
        if (cached.length > 0) {
            set((s) => ({ messages: { ...s.messages, [sessionId]: cached } }));
        }
        return cached;
    },

    trimMessagesToEntryWindow: (sessionId, maxServerCount = ENTRY_MESSAGE_WINDOW) => {
        const existing = get().messages[sessionId] ?? [];
        if (existing.length === 0) {
            return existing;
        }
        const trimmed = filterByHistoryCutoff(
            sessionId,
            trimToEntryWindow(existing, maxServerCount),
            get().inbox,
        );
        if (trimmed.length === existing.length) {
            return existing;
        }
        // Memory only — leave localStorage history intact until the next persist.
        set((s) => ({ messages: { ...s.messages, [sessionId]: trimmed } }));
        return trimmed;
    },

    setMessages: (sessionId, messages) => {
        // Prefer merge semantics so callers that still use setMessages don't wipe ephemerals.
        const existing = get().messages[sessionId] ?? [];
        const ephemeral = existing.filter((m) => !hasServerId(m) && m.client_message_id);
        const enriched = filterByHistoryCutoff(
            sessionId,
            enrichReplies(mergeMessagesById(messages, ephemeral)),
            get().inbox,
        );
        persist(sessionId, enriched);
        set((s) => ({ messages: { ...s.messages, [sessionId]: enriched } }));
    },

    mergeMessages: (sessionId, incoming) => {
        const existing = get().messages[sessionId] ?? [];
        const merged = filterByHistoryCutoff(
            sessionId,
            enrichReplies(mergeMessagesById(existing, incoming)),
            get().inbox,
        );
        persist(sessionId, merged);
        set((s) => ({ messages: { ...s.messages, [sessionId]: merged } }));
    },

    mergeMediaUrls: (sessionId, urlMap) => {
        const existing = get().messages[sessionId] ?? [];
        let changed = false;
        const next = existing.map((message) => {
            const ref = message.media_ref;
            if (!ref || !urlMap[ref]) {
                return message;
            }
            const entry = urlMap[ref];
            const patch: Partial<ChatMessage> = {};
            if (entry.media_url && !message.media_url) {
                patch.media_url = entry.media_url;
            }
            if (entry.thumbnail_url && !message.thumbnail_url) {
                patch.thumbnail_url = entry.thumbnail_url;
            }
            if (Object.keys(patch).length === 0) {
                return message;
            }
            changed = true;
            return { ...message, ...patch };
        });
        if (!changed) {
            return;
        }
        persist(sessionId, next);
        set((s) => ({ messages: { ...s.messages, [sessionId]: next } }));
    },

    removeMessage: (sessionId, predicate) => {
        const existing = get().messages[sessionId] ?? [];
        const next = existing.filter((m) => !predicate(m));
        persist(sessionId, next);
        set((s) => ({ messages: { ...s.messages, [sessionId]: next } }));
    },

    applyMessageDeleted: (sessionId, payload) => {
        const existing = get().messages[sessionId] ?? [];
        const filtered = existing.filter((m) => !matchesDeletedMessage(m, payload));
        const next = stripReplyToDeletedParent(filtered, payload);
        persist(sessionId, next);
        set((s) => ({ messages: { ...s.messages, [sessionId]: next } }));
    },

    applyMessageEdited: (sessionId, edit) => {
        const existing = get().messages[sessionId] ?? [];
        const next = applyMessageEditedToList(existing, edit);
        if (next !== existing) {
            persist(sessionId, next);
            set((s) => ({ messages: { ...s.messages, [sessionId]: next } }));
        }

        // Inbox preview is a separate cache — still patch even when the thread
        // body was already applied (next === existing) or last_message_id is missing.
        const inboxRow = get().inbox.find((row) => row.session_id === sessionId);
        const listForLast = next !== existing ? next : existing;
        if (!editTargetsInboxLastMessage(inboxRow, listForLast, edit) || !inboxRow) {
            return;
        }

        const editId = edit.message_id != null && edit.message_id > 0 ? Number(edit.message_id) : null;
        get().upsertInboxItem({
            ...inboxRow,
            last_message_preview: edit.body.slice(0, 120),
            ...(editId != null && inboxRow.last_message_id == null
                ? { last_message_id: editId }
                : {}),
        });
    },

    patchMessage: (sessionId, messageId, patch) => {
        const existing = get().messages[sessionId] ?? [];
        const next = existing.map((m) => (m.id === messageId ? { ...m, ...patch } : m));
        persist(sessionId, next);
        set((s) => ({ messages: { ...s.messages, [sessionId]: next } }));
    },

    patchMessageByClientId: (sessionId, clientMessageId, patch) => {
        const existing = get().messages[sessionId] ?? [];
        const next = existing.map((m) =>
            m.client_message_id === clientMessageId ? { ...m, ...patch } : m,
        );
        persist(sessionId, next);
        set((s) => ({ messages: { ...s.messages, [sessionId]: next } }));
    },

    patchOptimisticFailure: (sessionId, clientMessageId) => {
        get().patchMessageByClientId(sessionId, clientMessageId, { _sendState: 'failed', _local: true });
    },

    patchOptimisticPending: (sessionId, clientMessageId) => {
        get().patchMessageByClientId(sessionId, clientMessageId, { _sendState: 'pending', _local: true });
    },

    patchOptimisticSent: (sessionId, clientMessageId) => {
        get().patchMessageByClientId(sessionId, clientMessageId, { _sendState: 'sent', _local: true });
    },

    rebindPersisted: (payload) => {
        const sessionId = payload.session_id;
        const existing = get().messages[sessionId] ?? [];
        const next = rebindPersistedMessage(existing, payload);
        if (next == null) {
            return false;
        }
        const enriched = enrichReplies(next);
        persist(sessionId, enriched);
        const bound = enriched.find(
            (m) => m.client_message_id === payload.client_message_id || m.id === payload.id,
        );
        if (bound && bound.id != null && bound.id > 0) {
            rebindCachedMessageId(sessionId, payload.client_message_id, bound);
        }
        set((s) => ({ messages: { ...s.messages, [sessionId]: enriched } }));
        return true;
    },

    applyReadReceipt: (sessionId, payload) => {
        const me = get().currentUserId;
        const existing = get().messages[sessionId] ?? [];
        const next = existing.map((m) => {
            if (me != null && m.sender_id === me && payload.reader_user_id !== me) {
                if (hasServerId(m) && (m.id as number) <= payload.partner_last_read_message_id) {
                    return { ...m, read_state: 'read' as MessageReadState };
                }
            }
            return m;
        });
        persist(sessionId, next);

        const inbox = get().inbox;
        const inboxChanged = inbox.some((row) => row.session_id === sessionId);
        const nextInbox = inboxChanged
            ? inbox.map((row) => {
                  if (row.session_id !== sessionId) {
                      return row;
                  }
                  if (me != null && payload.reader_user_id === me) {
                      locallyReadSessions.delete(sessionId);
                      return { ...row, unread_count: 0 };
                  }
                  if (payload.reader_user_id === row.partner?.id) {
                      return {
                          ...row,
                          last_message_read_state:
                              row.last_message_is_mine &&
                              row.last_message_id != null &&
                              row.last_message_id <= payload.partner_last_read_message_id
                                  ? ('read' as const)
                                  : row.last_message_read_state,
                      };
                  }
                  return row;
              })
            : inbox;

        if (inboxChanged) {
            saveCachedInbox(nextInbox);
        }

        set((s) => ({
            messages: { ...s.messages, [sessionId]: next },
            inbox: nextInbox,
        }));
    },

    applyReaction: (sessionId, payload) => {
        const me = get().currentUserId;
        const existing = get().messages[sessionId] ?? [];
        const next = existing.map((m) => {
            if (m.id !== payload.message_id) {
                return m;
            }
            const previous = m.reactions ?? [];
            const reactions = (payload.reactions ?? []).map((group) => {
                const prevGroup = previous.find((row) => row.emoji === group.emoji);
                let reacted = prevGroup?.reacted ?? group.reacted ?? false;
                if (me != null && payload.actor_user_id === me) {
                    if (payload.action === 'remove') {
                        reacted = false;
                    } else if (payload.action === 'set' && payload.emoji === group.emoji) {
                        reacted = true;
                    } else if (payload.action === 'set') {
                        reacted = false;
                    }
                }
                return { ...group, reacted };
            });
            return { ...m, reactions };
        });
        persist(sessionId, next);
        set((s) => ({ messages: { ...s.messages, [sessionId]: next } }));
    },
}));
