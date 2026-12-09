import { useCallback, useEffect, useRef } from 'react';
import { sendChatMessage, RealtimeNotConnectedError, type SendChatMessagePayload } from '@/lib/realtime-commands';
import {
    deliverOutboundMessage,
    isOutboundDeliveryInFlight,
} from '@/lib/chat-outbound-message';
import {
    incrementOutboxRetry,
    listOutboxForSession,
    listPendingOutbox,
    markOutboxFailed,
    removeOutbox,
    type OutboxEntry,
} from '@/lib/chat-message-store';
import type { ChatMessage, MediaKind, MediaViewMode } from '@/types/api';

interface OutboxPayload {
    session_id: number;
    content_type: 'Text' | 'Media';
    body?: string | null;
    media_ref?: string | null;
    media_kind?: MediaKind | null;
    reply_to_message_id?: number | null;
    reply_to_client_message_id?: string | null;
    media_view_mode?: MediaViewMode;
    media_view_duration_seconds?: number | null;
}

const MAX_BACKOFF_MS = 60_000;

function backoffMs(retryCount: number): number {
    return Math.min(1000 * 2 ** retryCount, MAX_BACKOFF_MS);
}

export function parseOutboxPayload(entry: OutboxEntry): OutboxPayload | null {
    try {
        return JSON.parse(entry.payload) as OutboxPayload;
    } catch {
        return null;
    }
}

function outboxPayloadToSendPayload(
    payload: OutboxPayload,
    clientMessageId: string,
): SendChatMessagePayload {
    const sendPayload: SendChatMessagePayload = {
        content_type: payload.content_type,
        body: payload.body ?? null,
        client_message_id: clientMessageId,
        reply_to_message_id: payload.reply_to_message_id ?? null,
        reply_to_client_message_id: payload.reply_to_client_message_id ?? null,
    };

    if (payload.content_type === 'Media') {
        sendPayload.media_ref = payload.media_ref ?? null;
        sendPayload.media_kind = payload.media_kind ?? null;
        if (payload.media_view_mode && payload.media_view_mode !== 'Normal') {
            sendPayload.media_view_mode = payload.media_view_mode;
            sendPayload.media_view_duration_seconds = payload.media_view_duration_seconds ?? null;
        }
    }

    return sendPayload;
}

export async function replayOutboxEntry(
    entry: OutboxEntry,
    handlers: {
        bindServerMessage: (clientMessageId: string, serverMessage: ChatMessage) => void;
        acknowledgeSent: (serverMessage: ChatMessage, clientMessageId?: string) => void;
        markFailed: (clientMessageId: string, error?: string | null) => void;
        wsConnected: boolean;
        onSuccess?: () => void;
    },
): Promise<boolean> {
    if (isOutboundDeliveryInFlight(entry.client_message_id)) {
        return false;
    }

    if (!handlers.wsConnected) {
        return false;
    }

    const payload = parseOutboxPayload(entry);
    if (!payload) {
        await markOutboxFailed(entry.client_message_id, 'invalid payload');
        handlers.markFailed(entry.client_message_id, 'invalid payload');
        return false;
    }

    await incrementOutboxRetry(entry.client_message_id);

    try {
        await deliverOutboundMessage({
            clientMessageId: entry.client_message_id,
            wsConnected: handlers.wsConnected,
            bindServerMessage: handlers.bindServerMessage,
            acknowledgeSent: (message, clientId) => {
                handlers.acknowledgeSent(message, clientId);
                void removeOutbox(entry.client_message_id);
            },
            markFailed: async (clientId, error) => {
                await markOutboxFailed(clientId, error);
                handlers.markFailed(clientId, error);
            },
            onSuccess: handlers.onSuccess,
            accept: () =>
                sendChatMessage(
                    payload.session_id,
                    outboxPayloadToSendPayload(payload, entry.client_message_id),
                    handlers.wsConnected,
                ),
        });
        return true;
    } catch (error) {
        if (error instanceof RealtimeNotConnectedError) {
            return false;
        }

        await markOutboxFailed(entry.client_message_id);
        handlers.markFailed(entry.client_message_id);
        return false;
    }
}

export function useChatOutboxReplay(params: {
    sessionId: number | null;
    enabled: boolean;
    wsConnected: boolean;
    bindServerMessage: (clientMessageId: string, serverMessage: ChatMessage) => void;
    acknowledgeSent: (serverMessage: ChatMessage, clientMessageId?: string) => void;
    markFailed: (clientMessageId: string, error?: string | null) => void;
    onReplaySuccess?: () => void;
}) {
    const replayInFlightRef = useRef(false);
    const lastReplayAtRef = useRef<Record<string, number>>({});
    const handlersRef = useRef(params);
    handlersRef.current = params;

    const replaySession = useCallback(async () => {
        const handlers = handlersRef.current;
        if (!handlers.enabled || !handlers.sessionId || replayInFlightRef.current) {
            return;
        }
        if (!handlers.wsConnected || !navigator.onLine) {
            return;
        }

        replayInFlightRef.current = true;
        try {
            const entries = await listOutboxForSession(handlers.sessionId);
            const pending = entries.filter((e) => e.status === 'pending' || e.status === 'failed');

            for (const entry of pending) {
                if (isOutboundDeliveryInFlight(entry.client_message_id)) {
                    continue;
                }

                const wait = backoffMs(entry.retry_count);
                const lastAt = lastReplayAtRef.current[entry.client_message_id] ?? 0;
                if (Date.now() - lastAt < wait) {
                    continue;
                }
                lastReplayAtRef.current[entry.client_message_id] = Date.now();

                await replayOutboxEntry(entry, {
                    bindServerMessage: handlers.bindServerMessage,
                    acknowledgeSent: handlers.acknowledgeSent,
                    markFailed: handlers.markFailed,
                    wsConnected: handlers.wsConnected,
                    onSuccess: handlers.onReplaySuccess,
                });
            }
        } finally {
            replayInFlightRef.current = false;
        }
    }, []);

    useEffect(() => {
        if (!params.enabled) {
            return;
        }

        const onOnline = () => {
            void replaySession();
        };

        const onVisible = () => {
            if (document.visibilityState === 'visible') {
                void replaySession();
            }
        };

        window.addEventListener('online', onOnline);
        document.addEventListener('visibilitychange', onVisible);
        void replaySession();

        return () => {
            window.removeEventListener('online', onOnline);
            document.removeEventListener('visibilitychange', onVisible);
        };
    }, [params.enabled, params.sessionId, params.wsConnected, replaySession]);

    useEffect(() => {
        if (!params.enabled || !params.wsConnected) {
            return;
        }

        void replaySession();
    }, [params.enabled, params.wsConnected, replaySession]);

    return { replaySession };
}

export async function replayAllPendingOutbox(
    handlers: Parameters<typeof replayOutboxEntry>[1],
): Promise<void> {
    const entries = await listPendingOutbox();
    for (const entry of entries) {
        if (isOutboundDeliveryInFlight(entry.client_message_id)) {
            continue;
        }
        await replayOutboxEntry(entry, handlers);
    }
}
