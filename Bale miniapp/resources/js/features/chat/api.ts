import {
    apiGet,
    apiPost,
    apiRequest,
    apiUploadForm,
    apiFetchBlob,
    apiFetchBlobWithProgress,
    getAuthToken,
    streamResponseToBlob,
} from '@/platform/api/client';
import { CHAT_API, CHAT_PRESENCE_API, CORE_API, REALTIME_CONFIG_URL } from '@/platform/api/endpoints';
import { encodeMediaRef } from './lib/messages';
import { buildRealtimeConfigFromCore } from './realtimeConfig';
import {
    cancelFetchRequest,
    createRequestId,
    waitForFetchResponse,
    type ChatInboxFetchedPayload,
    type ChatMessagesDeletedFetchedPayload,
    type ChatMessagesEditedFetchedPayload,
    type ChatMessagesFetchedPayload,
} from './realtime/fetch';
import {
    waitForSessionChannelWhisper,
    waitForUserChannelWhisper,
    whisperDeleteMessage,
    whisperDeleteChat,
    whisperEditMessage,
    whisperFetchDeletedMessages,
    whisperFetchEditedMessages,
    whisperFetchInbox,
    whisperFetchMessages,
} from './realtime/fetchCommands';
import { waitUntilMemberRpcReady } from './realtime/memberRpcReady';
import type {
    ChatInboxItem,
    ChatMediaUploadResponse,
    ChatMediaUrlEntry,
    ChatMessage,
    ChatMessageAccepted,
    ChatSession,
    MediaKind,
    MediaViewMode,
    PaginatedMessages,
    RealtimeConfig,
    RealtimeTokenResponse,
} from './types';

interface SessionsResponse {
    data?: ChatInboxItem[];
    meta?: { current_page?: number; last_page?: number; total?: number };
}

export interface ListMessagesParams {
    afterId?: number;
    beforeId?: number;
    page?: number;
    perPage?: number;
}

export interface SendMessageOptions {
    replyToMessageId?: number;
    replyToClientMessageId?: string;
    clientMessageId?: string;
    mediaViewMode?: MediaViewMode;
    mediaViewDurationSeconds?: number;
}

function sendBodyExtras(options: SendMessageOptions): Record<string, unknown> {
    return {
        ...(options.replyToClientMessageId
            ? { reply_to_client_message_id: options.replyToClientMessageId }
            : options.replyToMessageId != null
              ? { reply_to_message_id: options.replyToMessageId }
              : {}),
        ...(options.clientMessageId ? { client_message_id: options.clientMessageId } : {}),
        ...(options.mediaViewMode && options.mediaViewMode !== 'Normal'
            ? {
                  media_view_mode: options.mediaViewMode,
                  ...(options.mediaViewDurationSeconds != null
                      ? { media_view_duration_seconds: options.mediaViewDurationSeconds }
                      : {}),
              }
            : {}),
    };
}

function qs(params: Record<string, string | number | undefined>): string {
    const usp = new URLSearchParams();
    for (const [key, value] of Object.entries(params)) {
        if (value !== undefined && value !== null) {
            usp.set(key, String(value));
        }
    }
    const s = usp.toString();
    return s ? `?${s}` : '';
}

/**
 * Result of an on-demand media download. `blob` is present when we obtained the
 * raw bytes (so they can be persisted to the IndexedDB cache); it's null only on
 * the cross-origin fallback where the tag loads the URL directly.
 */
export interface MediaDownloadResult {
    blob: Blob | null;
    url: string;
}

/**
 * Stream an absolute (already-signed) media URL into an object URL with
 * progress. If the browser blocks reading the body (cross-origin without CORS),
 * we hand back the URL itself so the <img>/<video>/<audio> tag can load it.
 */
async function downloadFromDirectUrl(
    url: string,
    onProgress?: (ratio: number) => void,
    signal?: AbortSignal,
): Promise<MediaDownloadResult> {
    try {
        const res = await fetch(url, { signal });
        if (!res.ok) {
            throw new Error(`media fetch ${res.status}`);
        }
        const blob = await streamResponseToBlob(res, onProgress);
        return { blob, url: URL.createObjectURL(blob) };
    } catch (error) {
        if (signal?.aborted) {
            throw error;
        }
        onProgress?.(1);
        return { blob: null, url };
    }
}

export const chatApi = {
    buildRealtimeConfigFromCore,

    realtimeToken: async (): Promise<RealtimeTokenResponse> => {
        // Prefer same-origin BFF relay — direct browser→Core often fails in Bale WebView
        // (ERR_NETWORK_CHANGED / hang) even when Core is up.
        const raw = await apiGet<RealtimeConfig & { realtime?: RealtimeConfig }>(REALTIME_CONFIG_URL);
        const realtime = buildRealtimeConfigFromCore(raw);

        return {
            token: getAuthToken(),
            realtime,
            expires_at: null,
            contract_version: realtime.contract_version,
            realtime_payload_version: realtime.realtime_payload_version,
        };
    },

    realtimeConfigFromBootstrap: (raw: RealtimeConfig): RealtimeTokenResponse => {
        const realtime = buildRealtimeConfigFromCore(raw);
        return {
            token: getAuthToken(),
            realtime,
            expires_at: null,
            contract_version: realtime.contract_version,
            realtime_payload_version: realtime.realtime_payload_version,
        };
    },

    listSessions: (page = 1, perPage = 30) =>
        apiGet<SessionsResponse>(`/sessions${qs({ page, per_page: perPage })}`, CHAT_API),

    /**
     * WS `client-fetch-inbox` only (contract 5.0.0 — no REST fallback).
     * Queues until the user channel is available.
     */
    listSessionsPreferWs: async (page = 1, perPage = 30, _wsConnected = false) => {
        await waitUntilMemberRpcReady();
        await waitForUserChannelWhisper();

        for (;;) {
            const requestId = createRequestId();
            const pending = waitForFetchResponse<ChatInboxFetchedPayload>(requestId);

            if (!whisperFetchInbox({ request_id: requestId, page, per_page: perPage })) {
                cancelFetchRequest(requestId);
                void pending.catch(() => undefined);
                await waitForUserChannelWhisper();
                continue;
            }

            const payload = await pending;
            return { data: payload.data ?? [], meta: payload.meta };
        }
    },

    getSession: (sessionId: number) => apiGet<ChatSession>(`/sessions/${sessionId}`, CHAT_API),

    getActive: () => apiGet<ChatSession | { session: null }>('/active', CHAT_API),

    listMessages: (sessionId: number, params: ListMessagesParams = {}) => {
        const query: Record<string, string | number | undefined> = {
            session_id: sessionId,
            per_page: params.perPage ?? 30,
        };
        if (params.afterId != null) {
            query.after_id = params.afterId;
        } else if (params.beforeId != null) {
            query.before_id = params.beforeId;
        } else {
            query.page = params.page ?? 1;
        }
        return apiGet<PaginatedMessages | ChatMessage[]>(`/messages${qs(query)}`, CHAT_API);
    },

    /**
     * WS `client-fetch-messages` only (contract 5.0.0 — no REST fallback).
     */
    listMessagesPreferWs: async (
        sessionId: number,
        params: ListMessagesParams = {},
        _wsConnected = false,
    ) => {
        await waitForSessionChannelWhisper(sessionId);

        for (;;) {
            const requestId = createRequestId();
            const perPage = params.perPage ?? 30;
            const data: {
                request_id: string;
                page?: number;
                per_page: number;
                after_id?: number;
                before_id?: number;
            } = {
                request_id: requestId,
                per_page: perPage,
            };

            if (params.afterId != null) {
                data.after_id = params.afterId;
            } else if (params.beforeId != null) {
                data.before_id = params.beforeId;
            } else {
                data.page = params.page ?? 1;
            }

            const pending = waitForFetchResponse<ChatMessagesFetchedPayload>(requestId);

            if (!whisperFetchMessages(sessionId, data)) {
                cancelFetchRequest(requestId);
                void pending.catch(() => undefined);
                await waitForSessionChannelWhisper(sessionId);
                continue;
            }

            const payload = await pending;
            return payload.data ? payload : (payload as unknown as ChatMessage[]);
        }
    },

    /**
     * WS `client-fetch-deleted-messages` only.
     */
    fetchDeletedMessagesPreferWs: async (
        sessionId: number,
        sinceMs: number,
        _wsConnected = false,
    ): Promise<ChatMessagesDeletedFetchedPayload | null> => {
        await waitForSessionChannelWhisper(sessionId);

        const requestId = createRequestId();
        const pending = waitForFetchResponse<ChatMessagesDeletedFetchedPayload>(requestId);

        if (!whisperFetchDeletedMessages(sessionId, { request_id: requestId, since: sinceMs })) {
            cancelFetchRequest(requestId);
            void pending.catch(() => undefined);
            return null;
        }

        try {
            return await pending;
        } catch {
            return null;
        }
    },

    /**
     * WS `client-delete-message` only (contract 5.0.0 — no REST fallback).
     */
    deleteMessagePreferWs: async (
        sessionId: number,
        params: { messageId?: number | null; clientMessageId?: string | null },
        _wsConnected = false,
    ): Promise<void> => {
        const data: { message_id?: number; client_message_id?: string } = {};
        if (params.messageId != null && params.messageId > 0) {
            data.message_id = params.messageId;
        }
        if (params.clientMessageId) {
            data.client_message_id = params.clientMessageId;
        }

        await waitForSessionChannelWhisper(sessionId);
        for (;;) {
            if (whisperDeleteMessage(sessionId, data)) {
                return;
            }
            await waitForSessionChannelWhisper(sessionId);
        }
    },

    /**
     * WS `client-delete-chat` only (contract 5.1.0 — no REST).
     */
    deleteChatPreferWs: async (sessionId: number, forBoth = false): Promise<void> => {
        await waitForUserChannelWhisper();
        for (;;) {
            if (whisperDeleteChat({ session_id: sessionId, for_both: forBoth })) {
                return;
            }
            await waitForUserChannelWhisper();
        }
    },

    /**
     * WS `client-fetch-edited-messages` only.
     */
    fetchEditedMessagesPreferWs: async (
        sessionId: number,
        sinceMs: number,
        _wsConnected = false,
    ): Promise<ChatMessagesEditedFetchedPayload | null> => {
        await waitForSessionChannelWhisper(sessionId);

        const requestId = createRequestId();
        const pending = waitForFetchResponse<ChatMessagesEditedFetchedPayload>(requestId);

        if (!whisperFetchEditedMessages(sessionId, { request_id: requestId, since: sinceMs })) {
            cancelFetchRequest(requestId);
            void pending.catch(() => undefined);
            return null;
        }

        try {
            return await pending;
        } catch {
            return null;
        }
    },

    /**
     * WS `client-edit-message` only (contract 5.0.0 — no REST fallback).
     */
    editMessagePreferWs: async (
        sessionId: number,
        params: { messageId?: number | null; clientMessageId?: string | null; body: string },
        _wsConnected = false,
    ): Promise<ChatMessage | { status: string } | void> => {
        const trimmed = params.body.trim();
        if (!trimmed) {
            throw new Error('edit body required');
        }

        const data: { message_id?: number; client_message_id?: string; body: string } = {
            body: trimmed,
        };
        if (params.messageId != null && params.messageId > 0) {
            data.message_id = params.messageId;
        }
        if (params.clientMessageId) {
            data.client_message_id = params.clientMessageId;
        }

        await waitForSessionChannelWhisper(sessionId);
        for (;;) {
            if (whisperEditMessage(sessionId, data)) {
                return;
            }
            await waitForSessionChannelWhisper(sessionId);
        }
    },

    /**
     * First DirectChat bootstrap + pending follow-ups (contract 5.21.0).
     * While gate is pending, only this path may send (each send may charge again).
     * After accept, in-thread send is WS whisper — never use REST POST /messages.
     */
    sendDirect: (targetUserId: number, body: string, options: SendMessageOptions = {}) =>
        apiPost<ChatMessageAccepted>(
            '/direct-chat/messages',
            {
                target_user_id: targetUserId,
                content_type: 'Text',
                body,
                ...sendBodyExtras(options),
            },
            CORE_API,
        ),

    /** Contract 5.21.0 — recipient accepts pending DirectChat gate (free). */
    acceptDirectChat: (sessionId: number) =>
        apiPost<ChatSession>(`/direct-chat/sessions/${sessionId}/accept`, {}, CORE_API),

    /** Contract 5.21.0 — recipient rejects pending DirectChat gate (Ends session). */
    rejectDirectChat: (sessionId: number) =>
        apiPost<ChatSession>(`/direct-chat/sessions/${sessionId}/reject`, {}, CORE_API),

    uploadMedia: (file: File, mediaKind?: MediaKind) => {
        const form = new FormData();
        form.append('file', file);
        if (mediaKind) {
            form.append('media_kind', mediaKind);
        }
        return apiUploadForm<ChatMediaUploadResponse>('/media', form, {}, CHAT_API);
    },

    /** Core has no single-ref media-url route — encode for GET /chat/media/{encodedRef}. */
    resolveMediaUrl: async (mediaRef: string) => ({
        media_url: null as string | null,
        encoded_ref: encodeMediaRef(mediaRef),
    }),

    resolveMediaUrls: (sessionId: number, mediaRefs: string[]) =>
        apiPost<{ urls: Record<string, ChatMediaUrlEntry> }>(
            '/media/urls',
            { session_id: sessionId, media_refs: mediaRefs },
            CHAT_API,
        ),

    suggestReply: (sessionId: number) =>
        apiPost<{ text?: string; data?: { text?: string } }>(
            `/sessions/${sessionId}/ai/suggest-reply`,
            {},
            CHAT_API,
        ).then((response) => {
            if (response && typeof response === 'object' && 'data' in response && response.data?.text) {
                return response.data.text;
            }
            return (response as { text?: string }).text ?? '';
        }),

    fetchMediaObjectUrl: async (encodedRef: string): Promise<string> => {
        const blob = await apiFetchBlob(`/media/${encodedRef}`, CHAT_API);
        return URL.createObjectURL(blob);
    },

    /**
     * On-demand media download (Telegram-style tap-to-download) that resolves a
     * playable object URL while reporting real byte-progress. Prefers the
     * authenticated same-origin stream (`encoded_ref`) so progress + cancel work;
     * for a directly-signed `media_url` it streams when CORS allows and otherwise
     * falls back to returning the URL so the media tag can still load it.
     */
    downloadMedia: async (
        source: { mediaRef?: string | null; mediaUrl?: string | null },
        onProgress?: (ratio: number) => void,
        signal?: AbortSignal,
    ): Promise<MediaDownloadResult> => {
        if (source.mediaRef) {
            const resolved = await chatApi.resolveMediaUrl(source.mediaRef);
            if (resolved.encoded_ref) {
                const blob = await apiFetchBlobWithProgress(
                    `/media/${resolved.encoded_ref}`,
                    CHAT_API,
                    onProgress,
                    signal,
                );
                return { blob, url: URL.createObjectURL(blob) };
            }
            if (resolved.media_url) {
                return downloadFromDirectUrl(resolved.media_url, onProgress, signal);
            }
        }
        if (source.mediaUrl) {
            return downloadFromDirectUrl(source.mediaUrl, onProgress, signal);
        }
        throw new Error('media source unavailable');
    },

    markRead: (sessionId: number, lastReadMessageId: number) =>
        apiPost<ChatInboxItem>(`/sessions/${sessionId}/read`, { last_read_message_id: lastReadMessageId }, CHAT_API),

    setReaction: (messageId: number, emoji: string) =>
        apiRequest<ChatMessage>(`/messages/${messageId}/reactions`, { method: 'PUT', body: JSON.stringify({ emoji }) }, CHAT_API),

    removeReaction: (messageId: number) =>
        apiRequest<{ removed: boolean }>(`/messages/${messageId}/reactions`, { method: 'DELETE' }, CHAT_API),

    pin: (sessionId: number) => apiPost<{ session: ChatInboxItem }>(`/sessions/${sessionId}/pin`, {}, CHAT_API),

    unpin: (sessionId: number) => apiRequest<{ unpinned: boolean }>(`/sessions/${sessionId}/pin`, { method: 'DELETE' }, CHAT_API),

    mute: (sessionId: number) => apiPost<{ session: ChatInboxItem }>(`/sessions/${sessionId}/mute`, {}, CHAT_API),

    unmute: (sessionId: number) => apiRequest<{ unmuted: boolean }>(`/sessions/${sessionId}/mute`, { method: 'DELETE' }, CHAT_API),

    /** Contract 5.11.0 — permanent unmatch via WS `client-member-rpc`. */
    unmatch: (sessionId: number) =>
        apiPost<{
            ended_session_ids?: number[];
            unmatched_at?: string;
        }>(`/sessions/${sessionId}/unmatch`, {}, CHAT_API),

    openMediaView: (messageId: number) => apiPost<ChatMessage>(`/messages/${messageId}/media-view/open`, {}, CHAT_API),

    closeMediaView: (messageId: number, elapsedMs?: number) =>
        apiPost<ChatMessage>(`/messages/${messageId}/media-view/close`, elapsedMs != null ? { elapsed_ms: elapsedMs } : {}, CHAT_API),

    setPresence: (sessionId: number) =>
        apiRequest<{ ok: boolean }>(
            '/presence',
            { method: 'PUT', body: JSON.stringify({ session_id: sessionId }) },
            CHAT_PRESENCE_API,
        ),

    clearPresence: () =>
        apiRequest<{ ok: boolean }>('/presence', { method: 'DELETE' }, CHAT_PRESENCE_API),
};
