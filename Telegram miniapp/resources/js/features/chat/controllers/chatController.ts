import { useStrangerStore } from '@/features/stranger/state/strangerStore';
import { ApiError, apiGet } from '@/platform/api/client';
import { mapCoreProfile } from '@/platform/api/coreMappers';
import type { UserProfile } from '@/platform/api/types';
import { routes } from '@/platform/api/endpoints';
import { errorMessage } from '@/platform/errors/userError';
import { navigateTo } from '@/platform/navigation';
import { chatApi } from '../api';
import { enrichInboxPartners } from '../lib/inboxPartners';
import { isChatFrozen } from '../lib/chatFreeze';
import { canComposeInSession } from '../lib/directChatGate';
import { loadDeletedSinceMs, loadEditedSinceMs, saveDeletedSinceMs, saveEditedSinceMs, savePartnerMeta } from '../lib/cache';
import { mergeChatPartners } from '../lib/partnerMerge';
import { refreshAiMatchListCache } from '@/features/stranger/api/aiMatchApi';
import { getTelegramViewerId } from '@/platform/lib/viewerId';
import { getCachedMedia, putCachedMedia } from '../lib/mediaCache';
import { MAX_CHAT_MEDIA_BYTES } from '../lib/format';
import {
    buildOptimisticReactions,
    enrichLeanListMedia,
    ENTRY_MESSAGE_WINDOW,
    hasServerId,
    maxServerId,
    minServerId,
    newClientMessageId,
    normalizeMessages,
    replyPreviewFromParent,
} from '../lib/messages';
import { useChatStore } from '../state/chatStore';
import { useMediaDownloadStore } from '../state/mediaDownloadStore';
import type { ChatMessage, MediaKind, MediaViewMode } from '../types';
import {
    ensureRealtime,
    hasSessionChannel,
    isRealtimeConnected,
    subscribeSession,
    whisperMarkRead,
    whisperReaction,
    whisperSendMessage,
    type WhisperSendPayload,
} from './realtimeController';

const ENTRY_PER_PAGE = ENTRY_MESSAGE_WINDOW;

/** Cap on holding the DirectChat send while realtime comes up before we subscribe. */
const REALTIME_SUBSCRIBE_WAIT_MS = 1_500;

/**
 * Fallback when Core's chat payload lacks partner gender/photo (or cache is cold).
 * Fetch the public profile once so the thread header (and, via cache, the inbox)
 * shows the right avatar.
 */
async function enrichSessionPartner(sessionId: number, partnerId: number | null): Promise<void> {
    if (!partnerId) {
        return;
    }
    try {
        const raw = await apiGet<Record<string, unknown>>(`/profile/${partnerId}`);
        const profile = mapCoreProfile(raw, partnerId) as UserProfile & {
            block_status?: { is_blocked_by_me?: boolean; is_blocked_by_them?: boolean };
        };
        if (raw.is_blocked_by_me != null || raw.blocked_by_me != null) {
            profile.block_status = {
                is_blocked_by_me: Boolean(raw.is_blocked_by_me ?? raw.blocked_by_me),
                is_blocked_by_them: Boolean(raw.is_blocked_by_them ?? raw.blocked_by_them),
            };
        }
        savePartnerMeta(partnerId, { gender: profile.gender ?? null, avatar_url: profile.avatar_url ?? null });
        const store = useChatStore.getState();
        const session = store.sessions[sessionId];
        if (session?.partner) {
            store.setSession({
                ...session,
                block_status: profile.block_status ?? session.block_status,
                partner: mergeChatPartners(session.partner, {
                    ...session.partner,
                    gender: profile.gender ?? session.partner.gender,
                    avatar_url: profile.avatar_url ?? session.partner.avatar_url,
                    display_name: session.partner.display_name || profile.display_name,
                }) ?? session.partner,
            });
        }

        const inboxRow = store.inbox.find((row) => row.session_id === sessionId);
        if (inboxRow?.partner) {
            store.upsertInboxItem({
                ...inboxRow,
                partner: {
                    ...inboxRow.partner,
                    gender: profile.gender ?? inboxRow.partner.gender,
                    avatar_url: profile.avatar_url ?? inboxRow.partner.avatar_url,
                    display_name: inboxRow.partner.display_name || profile.display_name,
                },
            });
        }
    } catch {
        // best-effort enrichment; ignore failures
    }
}

const log = (...args: unknown[]) => console.debug('[chat]', ...args);

let loadingInbox: Promise<void> | null = null;

export async function loadInbox(): Promise<void> {
    if (loadingInbox) {
        return loadingInbox;
    }

    loadingInbox = (async () => {
        const store = useChatStore.getState();
        store.hydrateInbox();
        const { inboxLoaded, inbox } = useChatStore.getState();
        const isColdStart = !inboxLoaded || inbox.length === 0;
        if (isColdStart) {
            store.setInboxFetching(true);
        }
        try {
            const response = await chatApi.listSessionsPreferWs(1, 50, isRealtimeConnected());
            const enriched = await enrichInboxPartners(response.data ?? []);
            store.setInbox(enriched);
        } catch (error) {
            log('loadInbox failed', error);
            if (isColdStart) {
                store.setInboxFetching(false);
            }
        }
    })().finally(() => {
        loadingInbox = null;
    });

    return loadingInbox;
}

async function resolveLeanMediaUrl(mediaRef: string): Promise<string | null> {
    try {
        const resolved = await chatApi.resolveMediaUrl(mediaRef);
        if (resolved.media_url) {
            return resolved.media_url;
        }
        if (resolved.encoded_ref) {
            return chatApi.fetchMediaObjectUrl(resolved.encoded_ref);
        }
    } catch (error) {
        log('resolveLeanMediaUrl failed', error);
    }
    return null;
}

const refreshingMedia = new Set<number>();

/** Re-mint a signed media_url when a cached/stale URL fails to load (contract 2.8.1). */
export async function refreshMessageMediaUrl(sessionId: number, messageId: number): Promise<void> {
    if (messageId <= 0 || refreshingMedia.has(messageId)) {
        return;
    }
    const store = useChatStore.getState();
    const message = (store.messages[sessionId] ?? []).find((m) => m.id === messageId);
    if (!message?.media_ref) {
        return;
    }
    if (message.media_url?.startsWith('blob:')) {
        return;
    }
    refreshingMedia.add(messageId);
    try {
        const freshUrl = await resolveLeanMediaUrl(message.media_ref);
        if (freshUrl) {
            store.patchMessage(sessionId, messageId, { media_url: freshUrl });
        }
    } finally {
        refreshingMedia.delete(messageId);
    }
}

const mediaAborters = new Map<number, AbortController>();

export async function startMediaDownload(message: ChatMessage): Promise<void> {
    const id = message.id;
    if (id == null || id <= 0 || (!message.media_ref && !message.media_url)) {
        return;
    }
    const dl = useMediaDownloadStore.getState();
    const current = dl.entries[id];
    if (current?.status === 'loading' || current?.status === 'done') {
        return;
    }

    const controller = new AbortController();
    mediaAborters.set(id, controller);
    dl.setEntry(id, { status: 'loading', progress: 0, url: undefined });

    try {
        const result = await chatApi.downloadMedia(
            { mediaRef: message.media_ref, mediaUrl: message.media_url },
            (ratio) => useMediaDownloadStore.getState().setEntry(id, { progress: ratio }),
            controller.signal,
        );
        if (result.blob && message.media_ref) {
            const telegramUserId = getTelegramViewerId();
            if (telegramUserId) {
                void putCachedMedia(telegramUserId, message.media_ref, result.blob);
            }
        }
        useMediaDownloadStore.getState().setEntry(id, {
            status: 'done',
            progress: 1,
            url: result.url,
            playOnReady: true,
        });
    } catch (error) {
        if (controller.signal.aborted) {
            useMediaDownloadStore.getState().reset(id);
        } else {
            log('startMediaDownload failed', error);
            useMediaDownloadStore.getState().setEntry(id, { status: 'error', progress: 0 });
        }
    } finally {
        mediaAborters.delete(id);
    }
}

export function cancelMediaDownload(messageId: number): void {
    mediaAborters.get(messageId)?.abort();
}

const hydratingMedia = new Set<number>();

export async function hydrateMediaFromCache(message: ChatMessage): Promise<void> {
    const id = message.id;
    if (id == null || id <= 0 || !message.media_ref || hydratingMedia.has(id)) {
        return;
    }
    const existing = useMediaDownloadStore.getState().entries[id];
    if (existing && existing.status !== 'idle') {
        return;
    }
    hydratingMedia.add(id);
    try {
        const telegramUserId = getTelegramViewerId();
        const blob = telegramUserId ? await getCachedMedia(telegramUserId, message.media_ref) : null;
        if (!blob) {
            return;
        }
        const current = useMediaDownloadStore.getState().entries[id];
        if (current && current.status !== 'idle') {
            return;
        }
        useMediaDownloadStore
            .getState()
            .setEntry(id, { status: 'done', progress: 1, url: URL.createObjectURL(blob) });
    } finally {
        hydratingMedia.delete(id);
    }
}

async function normalizeListMessages(response: unknown): Promise<ChatMessage[]> {
    const viewerId = ensureCurrentUserId();
    return enrichLeanListMedia(
        normalizeMessages(response),
        resolveLeanMediaUrl,
        (message) => viewerId != null && message.sender_id === viewerId,
    );
}

export function ensureCurrentUserId(): number | null {
    const store = useChatStore.getState();
    if (store.currentUserId != null) {
        return store.currentUserId;
    }
    const viewerId = useStrangerStore.getState().cachedProfile?.user_id ?? null;
    if (viewerId != null) {
        store.setCurrentUserId(viewerId);
    }
    return viewerId;
}

export type ReplyTarget = {
    replyToMessageId?: number;
    replyToClientMessageId?: string;
};

export function replyFieldsFromMessage(parent: ChatMessage | null | undefined): ReplyTarget {
    if (!parent) {
        return {};
    }
    if (hasServerId(parent)) {
        return { replyToMessageId: parent.id as number };
    }
    if (parent.client_message_id) {
        return { replyToClientMessageId: parent.client_message_id };
    }
    return {};
}

function buildOptimistic(
    sessionId: number,
    contentType: ChatMessage['content_type'],
    fields: Partial<ChatMessage>,
    clientMessageId: string,
): ChatMessage {
    return {
        id: null,
        session_id: sessionId,
        sender_id: ensureCurrentUserId() ?? -1,
        content_type: contentType,
        created_at: new Date().toISOString(),
        client_message_id: clientMessageId,
        _local: true,
        _sendState: 'pending',
        ...fields,
    };
}

function toWhisperPayload(
    contentType: 'Text' | 'Media',
    clientMessageId: string,
    fields: {
        body?: string | null;
        mediaRef?: string | null;
        mediaKind?: MediaKind | null;
        reply?: ReplyTarget;
        mediaViewMode?: MediaViewMode;
        mediaViewDurationSeconds?: number;
    },
): WhisperSendPayload {
    const payload: WhisperSendPayload = {
        content_type: contentType,
        client_message_id: clientMessageId,
        body: fields.body ?? null,
        media_ref: fields.mediaRef ?? null,
        media_kind: fields.mediaKind ?? null,
    };
    if (fields.reply?.replyToClientMessageId) {
        payload.reply_to_client_message_id = fields.reply.replyToClientMessageId;
    } else if (fields.reply?.replyToMessageId != null) {
        payload.reply_to_message_id = fields.reply.replyToMessageId;
    }
    if (fields.mediaViewMode && fields.mediaViewMode !== 'Normal') {
        payload.media_view_mode = fields.mediaViewMode;
        if (fields.mediaViewDurationSeconds != null) {
            payload.media_view_duration_seconds = fields.mediaViewDurationSeconds;
        }
    }
    return payload;
}

function deliverWhisper(sessionId: number, clientMessageId: string, payload: WhisperSendPayload): boolean {
    if (!isRealtimeConnected() || !hasSessionChannel(sessionId)) {
        useChatStore.getState().patchOptimisticPending(sessionId, clientMessageId);
        return false;
    }
    const ok = whisperSendMessage(sessionId, payload);
    if (ok) {
        useChatStore.getState().patchOptimisticSent(sessionId, clientMessageId);
    } else {
        useChatStore.getState().patchOptimisticPending(sessionId, clientMessageId);
    }
    return ok;
}

/** Replay pending/failed outbox rows for a session after WS reconnect (no REST send). */
export function replayPendingOutbox(sessionId: number): void {
    if (!isRealtimeConnected() || !hasSessionChannel(sessionId)) {
        return;
    }
    const store = useChatStore.getState();
    if (isChatFrozen(store.sessions[sessionId])) {
        return;
    }
    const rows = store.messages[sessionId] ?? [];
    for (const message of rows) {
        if (!message._local || !message.client_message_id) {
            continue;
        }
        if (message._sendState !== 'pending' && message._sendState !== 'failed') {
            continue;
        }
        if (message.content_type === 'Text') {
            const body = message.body?.trim();
            if (!body) {
                continue;
            }
            store.patchOptimisticPending(sessionId, message.client_message_id);
            deliverWhisper(
                sessionId,
                message.client_message_id,
                toWhisperPayload('Text', message.client_message_id, {
                    body,
                    reply: {
                        replyToMessageId: message.reply_to_message_id ?? undefined,
                        replyToClientMessageId: message.reply_to_client_message_id ?? undefined,
                    },
                }),
            );
            continue;
        }
        if (message.content_type === 'Media' && message.media_ref && message.media_kind) {
            store.patchOptimisticPending(sessionId, message.client_message_id);
            deliverWhisper(
                sessionId,
                message.client_message_id,
                toWhisperPayload('Media', message.client_message_id, {
                    body: message.body ?? null,
                    mediaRef: message.media_ref,
                    mediaKind: message.media_kind,
                    reply: {
                        replyToMessageId: message.reply_to_message_id ?? undefined,
                        replyToClientMessageId: message.reply_to_client_message_id ?? undefined,
                    },
                    mediaViewMode: message.media_view_mode,
                    mediaViewDurationSeconds: message.media_view_duration_seconds ?? undefined,
                }),
            );
        }
    }
}

/** Missed deletes via Redis cursor — must not hold entry-sync "Updating…". */
export async function syncDeletedMessages(sessionId: number): Promise<void> {
    if (!isRealtimeConnected() || !hasSessionChannel(sessionId)) {
        return;
    }

    try {
        const since = loadDeletedSinceMs(sessionId);
        const payload = await chatApi.fetchDeletedMessagesPreferWs(
            sessionId,
            since,
            true,
        );
        if (!payload) {
            return;
        }

        const store = useChatStore.getState();
        for (const deletion of payload.deletions) {
            store.applyMessageDeleted(sessionId, {
                message_id: deletion.message_id,
                client_message_id: deletion.client_message_id,
            });
        }

        if (payload.next_since > since) {
            saveDeletedSinceMs(sessionId, payload.next_since);
        }
    } catch (error) {
        log('syncDeletedMessages failed', error);
    }
}

/** Missed edits via Redis cursor — must not hold entry-sync "Updating…" (contract 3.10.0). */
export async function syncEditedMessages(sessionId: number): Promise<void> {
    if (!isRealtimeConnected() || !hasSessionChannel(sessionId)) {
        return;
    }

    try {
        const since = loadEditedSinceMs(sessionId);
        const payload = await chatApi.fetchEditedMessagesPreferWs(sessionId, since, true);
        if (!payload) {
            return;
        }

        const store = useChatStore.getState();
        for (const edit of payload.edits) {
            store.applyMessageEdited(sessionId, {
                message_id: edit.message_id,
                client_message_id: edit.client_message_id,
                body: edit.body,
                edited_at_ms: edit.edited_at_ms,
            });
        }

        if (payload.next_since > since) {
            saveEditedSinceMs(sessionId, payload.next_since);
        }
    } catch (error) {
        log('syncEditedMessages failed', error);
    }
}

/** Entry / reconnect sync: page=1&per_page=20 merged into local cache. */
export async function syncEntryWindow(sessionId: number): Promise<void> {
    const store = useChatStore.getState();
    store.setEntrySyncing(sessionId, true);
    // Missed deletes / edits: parallel; must not keep "Updating…" pending.
    void syncDeletedMessages(sessionId);
    void syncEditedMessages(sessionId);
    try {
        const response = await chatApi.listMessagesPreferWs(
            sessionId,
            { page: 1, perPage: ENTRY_PER_PAGE },
            isRealtimeConnected(),
        );
        store.mergeMessages(sessionId, await normalizeListMessages(response));
    } catch (error) {
        log('syncEntryWindow failed', error);
    } finally {
        store.setEntrySyncing(sessionId, false);
        // Second pass: Redis edits win over a stale page-1 list body (do not gate Updating…).
        void syncEditedMessages(sessionId);
    }
}

const loadingOlder = new Set<number>();
const exhaustedOlder = new Set<number>();

/** Test helper — clear scroll-up exhaustion flags between specs. */
export function resetOlderPagingForTests(): void {
    loadingOlder.clear();
    exhaustedOlder.clear();
}

export async function openSession(sessionId: number): Promise<void> {
    ensureCurrentUserId();
    const store = useChatStore.getState();

    store.hydrateSession(sessionId);
    if (!store.sessions[sessionId]) {
        const inboxRow = store.inbox.find((row) => row.session_id === sessionId);
        if (inboxRow?.partner) {
            store.setSession({
                id: sessionId,
                product_line: inboxRow.product_line,
                partner: inboxRow.partner,
                matched_via_like: Boolean(inboxRow.matched_via_like),
            });
        }
    }

    store.hydrateMessages(sessionId);
    // Drop prior scroll-up history from the UI window; older rows load via before_id.
    store.trimMessagesToEntryWindow(sessionId, ENTRY_PER_PAGE);
    exhaustedOlder.delete(sessionId);

    void chatApi
        .getSession(sessionId)
        .then((session) => {
            store.setSession(session);
            void enrichSessionPartner(sessionId, session.partner?.id ?? null);
        })
        .catch((error) => log('getSession failed', error));

    await syncEntryWindow(sessionId);
    void refreshAiMatchListCache();
}

export async function loadOlderMessages(sessionId: number): Promise<boolean> {
    if (loadingOlder.has(sessionId) || exhaustedOlder.has(sessionId)) {
        return false;
    }
    const store = useChatStore.getState();
    const existing = store.messages[sessionId] ?? [];
    const oldest = minServerId(existing);
    if (oldest === Number.MAX_SAFE_INTEGER) {
        return false;
    }
    loadingOlder.add(sessionId);
    try {
        const response = await chatApi.listMessagesPreferWs(
            sessionId,
            { beforeId: oldest, perPage: 30 },
            isRealtimeConnected(),
        );
        const older = await normalizeListMessages(response);
        if (older.length === 0) {
            exhaustedOlder.add(sessionId);
            return false;
        }
        store.mergeMessages(sessionId, older);
        return true;
    } catch (error) {
        log('loadOlderMessages failed', error);
        return false;
    } finally {
        loadingOlder.delete(sessionId);
    }
}

/** Kept for degraded UI when realtime never started; not used on the live WS path. */
export async function pollNewMessages(sessionId: number): Promise<void> {
    await syncEntryWindow(sessionId);
}

export async function sendText(
    sessionId: number,
    body: string,
    reply?: ReplyTarget | number | ChatMessage | null,
): Promise<void> {
    const trimmed = body.trim();
    if (!trimmed) {
        return;
    }
    const session = useChatStore.getState().sessions[sessionId];
    if (isChatFrozen(session) || !canComposeInSession(session)) {
        return;
    }
    const parent =
        reply && typeof reply === 'object' && 'content_type' in reply
            ? (reply as ChatMessage)
            : null;
    const replyTarget: ReplyTarget =
        typeof reply === 'number'
            ? { replyToMessageId: reply }
            : parent
              ? replyFieldsFromMessage(parent)
              : ((reply as ReplyTarget | null | undefined) ?? {});
    const cid = newClientMessageId();
    const store = useChatStore.getState();
    store.mergeMessages(sessionId, [
        buildOptimistic(
            sessionId,
            'Text',
            {
                body: trimmed,
                reply_to_message_id: replyTarget.replyToMessageId ?? null,
                reply_to_client_message_id: replyTarget.replyToClientMessageId ?? null,
                reply_to: replyPreviewFromParent(parent),
            },
            cid,
        ),
    ]);

    deliverWhisper(
        sessionId,
        cid,
        toWhisperPayload('Text', cid, { body: trimmed, reply: replyTarget }),
    );
}

export interface SendMediaArgs {
    sessionId: number;
    file: File;
    mediaKind: MediaKind;
    caption?: string;
    reply?: ReplyTarget;
    replyParent?: ChatMessage | null;
    replyToMessageId?: number;
    mediaViewMode?: MediaViewMode;
    mediaViewDurationSeconds?: number;
}

export async function sendMediaMessage(args: SendMediaArgs): Promise<void> {
    const {
        sessionId,
        file,
        mediaKind,
        caption,
        mediaViewMode,
        mediaViewDurationSeconds,
        replyParent,
    } = args;

    if (isChatFrozen(useChatStore.getState().sessions[args.sessionId])
        || !canComposeInSession(useChatStore.getState().sessions[args.sessionId])) {
        return;
    }

    if (file.size > MAX_CHAT_MEDIA_BYTES) {
        useStrangerStore.getState().showToast('حداکثر حجم فایل ۵۰ مگابایت است.', 'error');
        return;
    }

    const replyTarget: ReplyTarget =
        args.reply ??
        (replyParent
            ? replyFieldsFromMessage(replyParent)
            : args.replyToMessageId != null
              ? { replyToMessageId: args.replyToMessageId }
              : {});
    const cid = newClientMessageId();
    const store = useChatStore.getState();

    const localUrl = URL.createObjectURL(file);
    store.mergeMessages(sessionId, [
        buildOptimistic(
            sessionId,
            'Media',
            {
                media_kind: mediaKind,
                media_url: localUrl,
                media_view_mode: mediaViewMode ?? 'Normal',
                body: caption ?? null,
                reply_to_message_id: replyTarget.replyToMessageId ?? null,
                reply_to_client_message_id: replyTarget.replyToClientMessageId ?? null,
                reply_to: replyPreviewFromParent(replyParent ?? null),
            },
            cid,
        ),
    ]);

    try {
        const uploaded = await chatApi.uploadMedia(file, mediaKind);
        store.patchMessageByClientId(sessionId, cid, {
            media_ref: uploaded.media_ref,
            thumbnail_url: uploaded.thumbnail_url ?? undefined,
            media_url: uploaded.media_url || localUrl,
        });
        deliverWhisper(
            sessionId,
            cid,
            toWhisperPayload('Media', cid, {
                body: caption ?? null,
                mediaRef: uploaded.media_ref,
                mediaKind,
                reply: replyTarget,
                mediaViewMode,
                mediaViewDurationSeconds,
            }),
        );
        if (uploaded.media_url) {
            URL.revokeObjectURL(localUrl);
        }
    } catch (error) {
        store.patchOptimisticFailure(sessionId, cid);
        if (error instanceof ApiError) {
            useStrangerStore.getState().showToast(error.message, 'error');
        }
    }
}

export async function deleteFailedMessage(sessionId: number, message: ChatMessage): Promise<void> {
    if (!message._local || message._sendState !== 'failed' || !message.client_message_id) {
        return;
    }
    useChatStore.getState().removeMessage(
        sessionId,
        (m) => Boolean(m._local) && m.client_message_id === message.client_message_id,
    );
}

/**
 * Sender-only delete for everyone (contract 2.23.0).
 * Optimistic purge; whisper when connected, REST when not.
 */
export async function deleteMessageForEveryone(sessionId: number, message: ChatMessage): Promise<void> {
    if (message.content_type === 'System') {
        return;
    }

    const me = useChatStore.getState().currentUserId;
    if (me == null || message.sender_id !== me) {
        return;
    }

    const messageId = hasServerId(message) ? (message.id as number) : null;
    const clientMessageId = message.client_message_id ?? null;
    if (messageId == null && !clientMessageId) {
        return;
    }

    useChatStore.getState().applyMessageDeleted(sessionId, {
        message_id: messageId,
        client_message_id: clientMessageId,
    });

    try {
        await chatApi.deleteMessagePreferWs(
            sessionId,
            { messageId, clientMessageId },
            isRealtimeConnected() && hasSessionChannel(sessionId),
        );
    } catch (error) {
        log('deleteMessageForEveryone failed', error);
        // Optimistic remove already applied; live event / deleted sync will converge.
    }
}

/**
 * Sender-only edit for everyone (contract 3.10.0).
 * Optimistic patch; whisper when connected, REST when not. Never call with empty body.
 */
export async function editMessageForEveryone(
    sessionId: number,
    message: ChatMessage,
    body: string,
): Promise<void> {
    const trimmed = body.trim();
    if (!trimmed) {
        return;
    }

    if (message.content_type !== 'Text' && message.content_type !== 'Media') {
        return;
    }

    const me = useChatStore.getState().currentUserId;
    if (me == null || message.sender_id !== me) {
        return;
    }

    const messageId = hasServerId(message) ? (message.id as number) : null;
    const clientMessageId = message.client_message_id ?? null;
    if (messageId == null && !clientMessageId) {
        return;
    }

    useChatStore.getState().applyMessageEdited(sessionId, {
        message_id: messageId,
        client_message_id: clientMessageId,
        body: trimmed,
        edited_at: new Date().toISOString(),
    });

    try {
        const result = await chatApi.editMessagePreferWs(
            sessionId,
            { messageId, clientMessageId, body: trimmed },
            isRealtimeConnected() && hasSessionChannel(sessionId),
        );
        if (result && typeof result === 'object' && 'body' in result) {
            const updated = result as ChatMessage;
            useChatStore.getState().applyMessageEdited(sessionId, {
                message_id: updated.id,
                client_message_id: updated.client_message_id ?? clientMessageId,
                body: updated.body ?? trimmed,
                edited_at: updated.edited_at ?? new Date().toISOString(),
            });
        }
    } catch (error) {
        log('editMessageForEveryone failed', error);
        // Optimistic patch already applied; live event / edited sync will converge.
    }
}

export async function retryFailedMessage(sessionId: number, message: ChatMessage): Promise<void> {
    if (!message._local || message._sendState !== 'failed' || !message.client_message_id) {
        return;
    }

    const cid = message.client_message_id;
    const store = useChatStore.getState();
    store.patchOptimisticPending(sessionId, cid);

    if (message.content_type === 'Text') {
        const body = message.body?.trim();
        if (!body) {
            deleteFailedMessage(sessionId, message);
            return;
        }
        deliverWhisper(
            sessionId,
            cid,
            toWhisperPayload('Text', cid, {
                body,
                reply: {
                    replyToMessageId: message.reply_to_message_id ?? undefined,
                    replyToClientMessageId: message.reply_to_client_message_id ?? undefined,
                },
            }),
        );
        return;
    }

    if (message.content_type === 'Media' && message.media_kind) {
        if (message.media_ref) {
            deliverWhisper(
                sessionId,
                cid,
                toWhisperPayload('Media', cid, {
                    body: message.body ?? null,
                    mediaRef: message.media_ref,
                    mediaKind: message.media_kind,
                    reply: {
                        replyToMessageId: message.reply_to_message_id ?? undefined,
                        replyToClientMessageId: message.reply_to_client_message_id ?? undefined,
                    },
                    mediaViewMode: message.media_view_mode,
                    mediaViewDurationSeconds: message.media_view_duration_seconds ?? undefined,
                }),
            );
            return;
        }

        if (!message.media_url?.startsWith('blob:')) {
            store.patchOptimisticFailure(sessionId, cid);
            useStrangerStore.getState().showToast('امکان ارسال مجدد این رسانه وجود ندارد.', 'error');
            return;
        }

        try {
            const blob = await fetch(message.media_url).then((r) => r.blob());
            const ext = blob.type.split('/')[1] || 'bin';
            const file = new File([blob], `retry.${ext}`, { type: blob.type });
            const uploaded = await chatApi.uploadMedia(file, message.media_kind);
            store.patchMessageByClientId(sessionId, cid, { media_ref: uploaded.media_ref });
            deliverWhisper(
                sessionId,
                cid,
                toWhisperPayload('Media', cid, {
                    body: message.body ?? null,
                    mediaRef: uploaded.media_ref,
                    mediaKind: message.media_kind,
                    reply: {
                        replyToMessageId: message.reply_to_message_id ?? undefined,
                        replyToClientMessageId: message.reply_to_client_message_id ?? undefined,
                    },
                    mediaViewMode: message.media_view_mode,
                    mediaViewDurationSeconds: message.media_view_duration_seconds ?? undefined,
                }),
            );
        } catch (error) {
            store.patchOptimisticFailure(sessionId, cid);
            if (error instanceof ApiError) {
                useStrangerStore.getState().showToast(error.message, 'error');
            }
        }
    }
}

/** Instant DM — REST create path still returns 202; seed local + subscribe so persist can rebind. */
export async function startDirectMessage(targetUserId: number, body: string): Promise<number | null> {
    const trimmed = body.trim();
    if (!trimmed) {
        return null;
    }
    const cid = newClientMessageId();
    try {
        const accepted = await chatApi.sendDirect(targetUserId, trimmed, {
            clientMessageId: cid,
        });
        if (!accepted.session_id) {
            return null;
        }
        const sessionId = accepted.session_id;
        const store = useChatStore.getState();
        store.mergeMessages(sessionId, [
            buildOptimistic(sessionId, 'Text', { body: trimmed }, cid),
        ]);
        store.patchOptimisticSent(sessionId, cid);
        // `.ChatMessagePersisted` is the only event carrying client_message_id → server id,
        // and Core fires it on the session channel moments after this 202. Subscribing
        // before the caller navigates keeps it from landing on a channel we never joined.
        // Bounded + best-effort: a slow realtime start must not stall or fail the send.
        try {
            const realtimeReady = await Promise.race([
                ensureRealtime(),
                new Promise<boolean>((resolve) => {
                    setTimeout(() => resolve(false), REALTIME_SUBSCRIBE_WAIT_MS);
                }),
            ]);
            if (realtimeReady) {
                subscribeSession(sessionId);
            } else {
                void ensureRealtime().then((ok) => {
                    if (ok) {
                        subscribeSession(sessionId);
                    }
                });
            }
        } catch (error) {
            log('startDirectMessage subscribe failed', error);
        }
        return sessionId;
    } catch (error) {
        if (error instanceof ApiError) {
            useStrangerStore.getState().showToast(error.message, 'error');
        }
        return null;
    }
}

export async function toggleReaction(sessionId: number, message: ChatMessage, emoji: string): Promise<void> {
    if (!hasServerId(message)) {
        return;
    }
    const mine = (message.reactions ?? []).find((r) => r.reacted)?.emoji;
    const removing = mine === emoji;
    const nextReactions = buildOptimisticReactions(message, emoji, removing);
    useChatStore.getState().patchMessage(sessionId, message.id as number, { reactions: nextReactions });
    whisperReaction(sessionId, message.id as number, removing ? null : emoji);
}

/** Remove the viewer's own reaction (pill tap). */
export async function removeReaction(sessionId: number, message: ChatMessage): Promise<void> {
    if (!hasServerId(message)) {
        return;
    }
    const mineEmoji = (message.reactions ?? []).find((r) => r.reacted)?.emoji;
    if (!mineEmoji) {
        return;
    }
    const nextReactions = buildOptimisticReactions(message, mineEmoji, true);
    useChatStore.getState().patchMessage(sessionId, message.id as number, { reactions: nextReactions });
    whisperReaction(sessionId, message.id as number, null);
}

const pendingReadBySession = new Map<number, number>();

export async function markSessionReadUpTo(sessionId: number, lastReadMessageId: number): Promise<boolean> {
    if (lastReadMessageId <= 0) {
        return false;
    }

    pendingReadBySession.set(
        sessionId,
        Math.max(pendingReadBySession.get(sessionId) ?? 0, lastReadMessageId),
    );

    if (isRealtimeConnected() && hasSessionChannel(sessionId)) {
        const ok = whisperMarkRead(sessionId, lastReadMessageId);
        if (ok) {
            pendingReadBySession.delete(sessionId);
            return true;
        }
    }

    try {
        const item = await chatApi.markRead(sessionId, lastReadMessageId);
        useChatStore.getState().upsertInboxItem(item);
        pendingReadBySession.delete(sessionId);
        return true;
    } catch (error) {
        log('markSessionReadUpTo failed', sessionId, lastReadMessageId, error);
        return false;
    }
}

/** Replay pending read cursor after WS reconnect (mirrors replayPendingOutbox). */
export function replayPendingRead(sessionId: number): void {
    const pending = pendingReadBySession.get(sessionId);
    if (pending == null || pending <= 0) {
        return;
    }
    void markSessionReadUpTo(sessionId, pending);
}

export async function markSessionRead(sessionId: number): Promise<boolean> {
    const messages = useChatStore.getState().messages[sessionId] ?? [];
    const lastId = maxServerId(messages);
    return markSessionReadUpTo(sessionId, lastId);
}

/** Test helper — reset pending read queue between specs. */
export function resetPendingReadForTests(): void {
    pendingReadBySession.clear();
}

export async function togglePin(sessionId: number, isPinned: boolean): Promise<void> {
    try {
        if (isPinned) {
            await chatApi.unpin(sessionId);
            useChatStore.getState().upsertInboxItem({ session_id: sessionId, is_pinned: false });
        } else {
            await chatApi.pin(sessionId);
            useChatStore.getState().upsertInboxItem({ session_id: sessionId, is_pinned: true });
        }
    } catch (error) {
        if (error instanceof ApiError) {
            useStrangerStore.getState().showToast(error.message, 'error');
        }
    }
}

export async function toggleMute(sessionId: number, isMuted: boolean): Promise<void> {
    try {
        if (isMuted) {
            await chatApi.unmute(sessionId);
            useChatStore.getState().upsertInboxItem({ session_id: sessionId, is_muted: false, muted_at: null });
        } else {
            await chatApi.mute(sessionId);
            useChatStore.getState().upsertInboxItem({
                session_id: sessionId,
                is_muted: true,
                muted_at: new Date().toISOString(),
            });
        }
    } catch (error) {
        if (error instanceof ApiError) {
            useStrangerStore.getState().showToast(error.message, 'error');
        }
    }
}

/**
 * Soft-delete chat from inbox (contract 5.1.0). Optimistic — toast immediately; WS fire-and-forget.
 */
export function deleteChat(sessionId: number, forBoth = false): void {
    const store = useChatStore.getState();
    store.removeInboxItem(sessionId);
    store.clearSessionLocalState(sessionId);
    useStrangerStore.getState().showToast('گفتگو حذف شد', 'success');

    if (typeof window !== 'undefined' && window.location.pathname.includes(`/chat/${sessionId}`)) {
        navigateTo(routes.chatInbox, { replace: true });
    }

    void chatApi.deleteChatPreferWs(sessionId, forBoth).catch((error) => {
        log('deleteChat failed', error);
    });
}

/** Contract 5.21.0 — recipient accepts pending DirectChat gate (free). */
export async function acceptDirectChat(sessionId: number): Promise<void> {
    try {
        const session = await chatApi.acceptDirectChat(sessionId);
        useChatStore.getState().setSession(session);
        useStrangerStore.getState().showToast('الان می‌تونید چت کنید', 'success');
    } catch (error) {
        log('acceptDirectChat failed', error);
        useStrangerStore.getState().showToast(
            errorMessage(error, 'پذیرش گفتگو ناموفق بود.'),
            'error',
        );
        throw error;
    }
}

/**
 * Contract 5.21.0 — recipient rejects pending gate.
 * Session Ends and recipient inbox is soft-deleted — leave the thread.
 */
export async function rejectDirectChat(sessionId: number): Promise<void> {
    try {
        await chatApi.rejectDirectChat(sessionId);
        const store = useChatStore.getState();
        store.removeInboxItem(sessionId);
        store.clearSessionLocalState(sessionId);
        useStrangerStore.getState().showToast('گفتگو رد شد', 'success');
        navigateTo(routes.chatInbox, { replace: true });
    } catch (error) {
        log('rejectDirectChat failed', error);
        useStrangerStore.getState().showToast(
            errorMessage(error, 'رد گفتگو ناموفق بود.'),
            'error',
        );
        throw error;
    }
}

/**
 * Contract 5.21.0 — pending follow-up via POST /direct-chat/messages (paid again).
 * Must not use composer / WS send while gate is pending.
 */
export async function resendDirectMessage(sessionId: number, body: string): Promise<boolean> {
    const trimmed = body.trim();
    if (!trimmed) {
        return false;
    }
    const store = useChatStore.getState();
    const session = store.sessions[sessionId];
    const partnerId = session?.partner?.id;
    if (!partnerId) {
        useStrangerStore.getState().showToast('طرف گفتگو مشخص نیست.', 'error');
        return false;
    }
    const cid = newClientMessageId();
    store.mergeMessages(sessionId, [
        buildOptimistic(sessionId, 'Text', { body: trimmed }, cid),
    ]);
    try {
        const accepted = await chatApi.sendDirect(partnerId, trimmed, {
            clientMessageId: cid,
        });
        store.patchOptimisticSent(sessionId, cid);
        if (accepted.session_id && accepted.session_id !== sessionId) {
            // Should not happen for an existing pair, but keep store coherent.
            store.setSession({ ...session!, id: accepted.session_id });
        }
        try {
            const realtimeReady = await Promise.race([
                ensureRealtime(),
                new Promise<boolean>((resolve) => {
                    setTimeout(() => resolve(false), REALTIME_SUBSCRIBE_WAIT_MS);
                }),
            ]);
            if (realtimeReady) {
                subscribeSession(sessionId);
            }
        } catch (error) {
            log('resendDirectMessage subscribe failed', error);
        }
        return true;
    } catch (error) {
        store.patchOptimisticFailure(sessionId, cid);
        if (error instanceof ApiError) {
            useStrangerStore.getState().showToast(error.message, 'error');
        } else {
            useStrangerStore.getState().showToast(
                errorMessage(error, 'ارسال پیام ناموفق بود.'),
                'error',
            );
        }
        return false;
    }
}

/**
 * Permanent unmatch (contract 5.11.0): Ends shared chats, Global-blocks partner,
 * soft-deletes actor inbox. On success leave the thread like delete-chat.
 */
export async function unmatchChat(sessionId: number): Promise<void> {
    try {
        await chatApi.unmatch(sessionId);
        const store = useChatStore.getState();
        store.removeInboxItem(sessionId);
        store.clearSessionLocalState(sessionId);
        useStrangerStore.getState().showToast('آن‌مچ انجام شد', 'success');

        if (typeof window !== 'undefined' && window.location.pathname.includes(`/chat/${sessionId}`)) {
            navigateTo(routes.chatInbox, { replace: true });
        }
    } catch (error) {
        log('unmatchChat failed', error);
        useStrangerStore.getState().showToast(
            errorMessage(error, 'آن‌مچ ناموفق بود.'),
            'error',
        );
        throw error;
    }
}
