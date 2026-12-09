import { api } from '@/lib/api-client';
import {
    whisperFetchInbox,
    whisperFetchMessages,
    whisperFetchDeletedMessages,
    whisperFetchEditedMessages,
    hasUserCommandChannel,
    hasSessionCommandChannel,
} from '@/lib/realtime-commands';
import {
    createRequestId,
    cancelFetchRequest,
    waitForFetchResponse,
    type ChatInboxFetchedPayload,
    type ChatMessagesFetchedPayload,
    type ChatMessagesDeletedFetchedPayload,
    type ChatMessagesEditedFetchedPayload,
} from '@/lib/realtime-fetch';
import type {
    ChatInboxItem,
    ChatMessage,
    ChatMessageAccepted,
    ChatSession,
    MediaKind,
    MediaViewMode,
    Paginated,
} from '@/types/api';

function normalizeActiveSession(
    data: ChatSession | { session: ChatSession | null },
): ChatSession | null {
    if ('session' in data) {
        return data.session;
    }
    return data?.id ? data : null;
}

function emptyMessagesPage(): Paginated<ChatMessage> {
    return {
        data: [],
        links: { first: null, last: null, prev: null, next: null },
        meta: {
            current_page: 1,
            from: null,
            last_page: 1,
            path: '/api/chat/messages',
            per_page: 30,
            to: null,
            total: 0,
        },
    };
}

function normalizeMessagesPage(
    response: Paginated<ChatMessage> | ChatMessage[],
): Paginated<ChatMessage> {
    if (Array.isArray(response)) {
        return {
            data: response,
            links: { first: null, last: null, prev: null, next: null },
            meta: {
                current_page: 1,
                from: response.length > 0 ? 1 : null,
                last_page: 1,
                path: '/api/chat/messages',
                per_page: response.length || 30,
                to: response.length > 0 ? response.length : null,
                total: response.length,
            },
        };
    }

    if (response && Array.isArray(response.data)) {
        return response;
    }

    return emptyMessagesPage();
}

function emptyInboxPage(): Paginated<ChatInboxItem> {
    return {
        data: [],
        links: { first: null, last: null, prev: null, next: null },
        meta: {
            current_page: 1,
            from: null,
            last_page: 1,
            path: '/api/chat/sessions',
            per_page: 30,
            to: null,
            total: 0,
        },
    };
}

function normalizeInboxList(
    response: Paginated<ChatInboxItem> | ChatInboxItem[],
): Paginated<ChatInboxItem> {
    if (Array.isArray(response)) {
        return {
            data: response,
            links: { first: null, last: null, prev: null, next: null },
            meta: {
                current_page: 1,
                from: response.length > 0 ? 1 : null,
                last_page: 1,
                path: '/api/chat/sessions',
                per_page: response.length || 30,
                to: response.length > 0 ? response.length : null,
                total: response.length,
            },
        };
    }

    if (response && Array.isArray(response.data)) {
        return response;
    }

    return emptyInboxPage();
}

export type ChatMediaUploadResponse = {
    media_ref: string;
    media_kind: MediaKind;
    mime_type: string;
    size_bytes: number;
    media_url: string;
    thumbnail_ref?: string;
    thumbnail_url?: string;
};

export type ChatMediaUrlEntry = {
    media_url: string | null;
    thumbnail_url: string | null;
};

export type ChatMediaUrlsResponse = {
    urls: Record<string, ChatMediaUrlEntry>;
};

export type ListMessagesParams = {
    page?: number;
    perPage?: number;
    afterId?: number;
    beforeId?: number;
};

const DEFAULT_PER_PAGE = 30;

export const chatApi = {
    getActive: async (): Promise<ChatSession | null> => {
        const data = await api.get<ChatSession | { session: ChatSession | null }>('/chat/active');
        return normalizeActiveSession(data);
    },

    getSession: (sessionId: number) => api.get<ChatSession>(`/chat/sessions/${sessionId}`),

    listSessions: async (params: { page?: number; perPage?: number } = {}) => {
        const response = await api.get<Paginated<ChatInboxItem> | ChatInboxItem[]>('/chat/sessions', {
            page: params.page ?? 1,
            per_page: params.perPage ?? DEFAULT_PER_PAGE,
        });
        return normalizeInboxList(response);
    },

    /**
     * Prefer WS `client-fetch-inbox` when connected; fall back to REST.
     */
    listSessionsPreferWs: async (
        params: { page?: number; perPage?: number } = {},
        wsConnected = false,
    ) => {
        if (!wsConnected || !hasUserCommandChannel()) {
            return chatApi.listSessions(params);
        }

        const requestId = createRequestId();
        const page = params.page ?? 1;
        const perPage = params.perPage ?? DEFAULT_PER_PAGE;
        const pending = waitForFetchResponse<ChatInboxFetchedPayload>(requestId);

        if (!whisperFetchInbox({ request_id: requestId, page, per_page: perPage })) {
            cancelFetchRequest(requestId);
            void pending.catch(() => undefined);

            return chatApi.listSessions(params);
        }

        try {
            const payload = await pending;
            const { request_id: _rid, ...rest } = payload;

            return normalizeInboxList(rest as Paginated<ChatInboxItem> | ChatInboxItem[]);
        } catch {
            return chatApi.listSessions(params);
        }
    },

    pinSession: (sessionId: number) => api.post<ChatInboxItem>(`/chat/sessions/${sessionId}/pin`),

    unpinSession: (sessionId: number) =>
        api.delete<ChatInboxItem>(`/chat/sessions/${sessionId}/pin`),

    muteSession: (sessionId: number) => api.post<ChatInboxItem>(`/chat/sessions/${sessionId}/mute`),

    unmuteSession: (sessionId: number) =>
        api.delete<ChatInboxItem>(`/chat/sessions/${sessionId}/mute`),

    unmatchSession: (sessionId: number) =>
        api.post<{
            session_id: number;
            partner_user_id: number;
            ended_session_ids: number[];
            unmatched_at: string;
        }>(`/chat/sessions/${sessionId}/unmatch`),

    listMessages: async (sessionId: number, params: ListMessagesParams = {}) => {
        const perPage = params.perPage ?? DEFAULT_PER_PAGE;
        const query: Record<string, number> = {
            session_id: sessionId,
            per_page: perPage,
        };

        if (params.afterId != null) {
            query.after_id = params.afterId;
        } else if (params.beforeId != null) {
            query.before_id = params.beforeId;
        } else {
            query.page = params.page ?? 1;
        }

        const response = await api.get<Paginated<ChatMessage> | ChatMessage[]>('/chat/messages', query);
        return normalizeMessagesPage(response);
    },

    /**
     * Prefer WS `client-fetch-messages` when connected; fall back to REST.
     */
    listMessagesPreferWs: async (
        sessionId: number,
        params: ListMessagesParams = {},
        wsConnected = false,
    ) => {
        if (!wsConnected || !hasSessionCommandChannel(sessionId)) {
            return chatApi.listMessages(sessionId, params);
        }

        const requestId = createRequestId();
        const perPage = params.perPage ?? DEFAULT_PER_PAGE;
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

            return chatApi.listMessages(sessionId, params);
        }

        try {
            const payload = await pending;
            const { request_id: _rid, ...rest } = payload;

            return normalizeMessagesPage(rest as Paginated<ChatMessage> | ChatMessage[]);
        } catch {
            return chatApi.listMessages(sessionId, params);
        }
    },

    /**
     * Prefer WS `client-fetch-deleted-messages` when connected.
     * Fire-and-forget friendly — does not affect entry-sync "Updating…" state.
     */
    fetchDeletedMessagesPreferWs: async (
        sessionId: number,
        sinceMs: number,
        wsConnected = false,
    ): Promise<ChatMessagesDeletedFetchedPayload | null> => {
        if (!wsConnected || !hasSessionCommandChannel(sessionId)) {
            return null;
        }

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
     * Prefer WS `client-fetch-edited-messages` when connected.
     * Fire-and-forget friendly — does not affect entry-sync "Updating…" state.
     */
    fetchEditedMessagesPreferWs: async (
        sessionId: number,
        sinceMs: number,
        wsConnected = false,
    ): Promise<ChatMessagesEditedFetchedPayload | null> => {
        if (!wsConnected || !hasSessionCommandChannel(sessionId)) {
            return null;
        }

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

    uploadMedia: (file: File, mediaKind?: MediaKind) => {
        const form = new FormData();
        form.append('file', file);
        if (mediaKind) {
            form.append('media_kind', mediaKind);
        }

        return api.postForm<ChatMediaUploadResponse>('/chat/media', form);
    },

    resolveMediaUrls: (sessionId: number, mediaRefs: string[]) =>
        api.post<ChatMediaUrlsResponse>('/chat/media/urls', {
            session_id: sessionId,
            media_refs: mediaRefs,
        }),

    sendMessage: (
        sessionId: number,
        body: string,
        options?: { replyToMessageId?: number; clientMessageId?: string },
    ) =>
        api.post<ChatMessageAccepted>('/chat/messages', {
            session_id: sessionId,
            content_type: 'Text',
            body,
            ...(options?.replyToMessageId != null
                ? { reply_to_message_id: options.replyToMessageId }
                : {}),
            client_message_id: options?.clientMessageId,
        }),

    acceptMessage: (
        sessionId: number,
        payload: {
            content_type: 'Text' | 'Media';
            body?: string | null;
            media_ref?: string | null;
            media_kind?: MediaKind | null;
            reply_to_message_id?: number | null;
            media_view_mode?: MediaViewMode;
            media_view_duration_seconds?: number | null;
            client_message_id: string;
        },
    ) =>
        api.post<ChatMessageAccepted>('/chat/messages', {
            session_id: sessionId,
            ...payload,
        }),

    sendMediaMessage: (
        sessionId: number,
        mediaRef: string,
        mediaKind: MediaKind,
        options?: {
            body?: string;
            replyToMessageId?: number;
            mediaViewMode?: MediaViewMode;
            mediaViewDurationSeconds?: number;
            clientMessageId?: string;
        },
    ) =>
        api.post<ChatMessageAccepted>('/chat/messages', {
            session_id: sessionId,
            content_type: 'Media',
            media_ref: mediaRef,
            media_kind: mediaKind,
            ...(options?.body ? { body: options.body } : {}),
            ...(options?.replyToMessageId != null
                ? { reply_to_message_id: options.replyToMessageId }
                : {}),
            client_message_id: options?.clientMessageId,
            ...(options?.mediaViewMode && options.mediaViewMode !== 'Normal'
                ? {
                      media_view_mode: options.mediaViewMode,
                      ...(options.mediaViewDurationSeconds != null
                          ? { media_view_duration_seconds: options.mediaViewDurationSeconds }
                          : {}),
                  }
                : {}),
        }),

    shareProfile: (sessionId: number) =>
        api.post<ChatMessage>('/chat/share-profile', { session_id: sessionId }),

    markSessionRead: (sessionId: number, lastReadMessageId: number) =>
        api.post<ChatInboxItem>(`/chat/sessions/${sessionId}/read`, {
            last_read_message_id: lastReadMessageId,
        }),

    setMessageReaction: (messageId: number, emoji: string) =>
        api.put<ChatMessage>(`/chat/messages/${messageId}/reactions`, { emoji }),

    removeMessageReaction: (messageId: number) =>
        api.delete<ChatMessage>(`/chat/messages/${messageId}/reactions`),

    openMediaView: (messageId: number) =>
        api.post<ChatMessage>(`/chat/messages/${messageId}/media-view/open`),

    closeMediaView: (messageId: number, elapsedMs?: number) =>
        api.post<ChatMessage>(`/chat/messages/${messageId}/media-view/close`, {
            ...(elapsedMs != null ? { elapsed_ms: elapsedMs } : {}),
        }),

    suggestReply: (sessionId: number) =>
        api
            .post<{ text: string } | { data: { text: string } }>(
                `/chat/sessions/${sessionId}/ai/suggest-reply`,
            )
            .then((response) =>
                response && typeof response === 'object' && 'data' in response
                    ? (response as { data: { text: string } }).data
                    : (response as { text: string }),
            ),
};
