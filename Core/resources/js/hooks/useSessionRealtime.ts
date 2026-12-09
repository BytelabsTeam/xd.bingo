import { useEffect, useRef } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { getEcho } from '@/lib/echo';
import type {
    ChatReactionUpdatedPayload,
    ChatReadReceiptPayload,
} from '@/lib/chat-realtime-patches';
import {
    registerSessionCommandChannel,
    unregisterSessionCommandChannel,
} from '@/lib/realtime-commands';
import {
    settleFetchFailure,
    settleFetchSuccess,
    type ChatFetchFailedPayload,
    type ChatMessagesFetchedPayload,
} from '@/lib/realtime-fetch';
import {
    handleChatMessagePersisted,
    handleChatMessageReceived,
    handleChatMessageUpdated,
    handleChatMessageDeleted,
    handleChatReactionUpdated,
    handleChatReadReceiptUpdated,
    handleGameSessionUpdated,
    handleInboundSendMessageWhisper,
} from '@/lib/realtime-events';
import type { SendChatMessagePayload } from '@/lib/realtime-commands';
import { useAuth } from '@/hooks/useAuth';
import type { RealtimeConnectionState } from '@/lib/echo';
import type {
    ChatGameSession,
    ChatInboxItem,
    ChatMessage,
    ChatMessageDeletedPayload,
    ChatMessagePersistedPayload,
} from '@/types/api';

export interface SessionRealtimeCallbacks {
    onReadReceipt?: (payload: ChatReadReceiptPayload) => void;
    onReaction?: (
        payload: ChatReactionUpdatedPayload & {
            last_message_reactions_summary?: ChatInboxItem['last_message_reactions_summary'];
        },
    ) => void;
    onSessionSubscribed?: () => void;
    onChatMessagePersisted?: (payload: ChatMessagePersistedPayload) => void;
    onChatMessageDeleted?: (payload: ChatMessageDeletedPayload) => void;
    onTypingUpdated?: (payload: { user_id: number; is_typing: boolean }) => void;
    onPartnerMessage?: () => void;
}

export function useSessionRealtime(
    sessionId: number | null,
    enabled = true,
    callbacks?: SessionRealtimeCallbacks,
    connectionState: RealtimeConnectionState = 'disconnected',
): void {
    const queryClient = useQueryClient();
    const { member } = useAuth();
    const memberId = member?.id;
    const channelRef = useRef<ReturnType<NonNullable<ReturnType<typeof getEcho>>['private']> | null>(
        null,
    );
    const subscribedSessionIdRef = useRef<number | null>(null);
    const onReadReceiptRef = useRef(callbacks?.onReadReceipt);
    const onReactionRef = useRef(callbacks?.onReaction);
    const onSessionSubscribedRef = useRef(callbacks?.onSessionSubscribed);
    const onChatMessagePersistedRef = useRef(callbacks?.onChatMessagePersisted);
    const onChatMessageDeletedRef = useRef(callbacks?.onChatMessageDeleted);
    const onTypingUpdatedRef = useRef(callbacks?.onTypingUpdated);
    const onPartnerMessageRef = useRef(callbacks?.onPartnerMessage);

    onReadReceiptRef.current = callbacks?.onReadReceipt;
    onReactionRef.current = callbacks?.onReaction;
    onSessionSubscribedRef.current = callbacks?.onSessionSubscribed;
    onChatMessagePersistedRef.current = callbacks?.onChatMessagePersisted;
    onChatMessageDeletedRef.current = callbacks?.onChatMessageDeleted;
    onTypingUpdatedRef.current = callbacks?.onTypingUpdated;
    onPartnerMessageRef.current = callbacks?.onPartnerMessage;

    useEffect(() => {
        if (!enabled || sessionId == null) {
            if (subscribedSessionIdRef.current != null) {
                channelRef.current?.stopListening('.ChatMessageReceived');
                channelRef.current?.stopListening('.ChatMessagePersisted');
                channelRef.current?.stopListening('.ChatReadReceiptUpdated');
                channelRef.current?.stopListening('.ChatReactionUpdated');
                channelRef.current?.stopListening('.ChatMessageUpdated');
                channelRef.current?.stopListening('.ChatMessageDeleted');
                channelRef.current?.stopListening('.ChatMessagesFetched');
                channelRef.current?.stopListening('.ChatMessagesDeletedFetched');
                channelRef.current?.stopListening('.ChatMessagesEditedFetched');
                channelRef.current?.stopListening('.ChatFetchFailed');
                channelRef.current?.stopListening('.GameSessionUpdated');
                channelRef.current?.stopListening('.TypingUpdated');
                channelRef.current?.stopListeningForWhisper('send-message');
                unregisterSessionCommandChannel(subscribedSessionIdRef.current);
                getEcho()?.leave(`session.${subscribedSessionIdRef.current}`);
                channelRef.current = null;
                subscribedSessionIdRef.current = null;
            }

            return;
        }

        if (subscribedSessionIdRef.current === sessionId && channelRef.current) {
            return;
        }

        const echo = getEcho();
        if (!echo || connectionState !== 'connected') {
            return;
        }

        if (subscribedSessionIdRef.current != null && subscribedSessionIdRef.current !== sessionId) {
            channelRef.current?.stopListening('.ChatMessageReceived');
            channelRef.current?.stopListening('.ChatMessagePersisted');
            channelRef.current?.stopListening('.ChatReadReceiptUpdated');
            channelRef.current?.stopListening('.ChatReactionUpdated');
            channelRef.current?.stopListening('.ChatMessageUpdated');
            channelRef.current?.stopListening('.ChatMessageDeleted');
            channelRef.current?.stopListening('.ChatMessagesFetched');
            channelRef.current?.stopListening('.ChatMessagesDeletedFetched');
            channelRef.current?.stopListening('.ChatMessagesEditedFetched');
            channelRef.current?.stopListening('.ChatFetchFailed');
            channelRef.current?.stopListening('.GameSessionUpdated');
            channelRef.current?.stopListening('.TypingUpdated');
            channelRef.current?.stopListeningForWhisper('send-message');
            unregisterSessionCommandChannel(subscribedSessionIdRef.current);
            echo.leave(`session.${subscribedSessionIdRef.current}`);
        }

        const channel = echo.private(`session.${sessionId}`);
        channelRef.current = channel;
        subscribedSessionIdRef.current = sessionId;

        channel.subscribed(() => {
            registerSessionCommandChannel(sessionId, channel);
            onSessionSubscribedRef.current?.();
        });

        channel.listen('.ChatMessageReceived', (message: ChatMessage) => {
            if (message.sender_id != null && message.sender_id !== memberId) {
                onPartnerMessageRef.current?.();
            }
            handleChatMessageReceived(queryClient, sessionId, message, memberId);
        });

        channel.listenForWhisper('send-message', (payload: SendChatMessagePayload) => {
            handleInboundSendMessageWhisper(queryClient, sessionId, payload, memberId);
        });

        channel.listen('.ChatMessagePersisted', (payload: ChatMessagePersistedPayload) => {
            handleChatMessagePersisted(queryClient, sessionId, payload, {
                onMissingLocalRow: () => onChatMessagePersistedRef.current?.(payload),
            });
            onChatMessagePersistedRef.current?.(payload);
        });

        channel.listen('.ChatReadReceiptUpdated', (payload: ChatReadReceiptPayload) => {
            handleChatReadReceiptUpdated(queryClient, sessionId, payload, memberId);
            onReadReceiptRef.current?.(payload);
        });

        channel.listen(
            '.ChatReactionUpdated',
            (
                payload: ChatReactionUpdatedPayload & {
                    last_message_reactions_summary?: ChatInboxItem['last_message_reactions_summary'];
                },
            ) => {
                handleChatReactionUpdated(queryClient, sessionId, payload, memberId);
                onReactionRef.current?.(payload);
            },
        );

        channel.listen(
            '.ChatMessageUpdated',
            (payload: { viewer_user_id: number; message: ChatMessage }) => {
                handleChatMessageUpdated(queryClient, sessionId, payload, memberId);
            },
        );

        channel.listen('.ChatMessageDeleted', (payload: ChatMessageDeletedPayload) => {
            handleChatMessageDeleted(queryClient, sessionId, payload);
            onChatMessageDeletedRef.current?.(payload);
        });

        channel.listen('.ChatMessagesFetched', (payload: ChatMessagesFetchedPayload) => {
            settleFetchSuccess(payload.request_id, payload);
        });

        channel.listen('.ChatMessagesDeletedFetched', (payload: import('@/lib/realtime-fetch').ChatMessagesDeletedFetchedPayload) => {
            settleFetchSuccess(payload.request_id, payload);
        });

        channel.listen('.ChatMessagesEditedFetched', (payload: import('@/lib/realtime-fetch').ChatMessagesEditedFetchedPayload) => {
            settleFetchSuccess(payload.request_id, payload);
        });

        channel.listen('.ChatFetchFailed', (payload: ChatFetchFailedPayload) => {
            settleFetchFailure(payload);
        });

        channel.listen('.GameSessionUpdated', (game: ChatGameSession | null) => {
            handleGameSessionUpdated(queryClient, sessionId, game);
        });

        channel.listen(
            '.TypingUpdated',
            (payload: { session_id: number; user_id: number; is_typing: boolean }) => {
                if (payload.user_id !== memberId) {
                    onTypingUpdatedRef.current?.(payload);
                }
            },
        );

        return () => {
            if (subscribedSessionIdRef.current !== sessionId) {
                return;
            }

            channel.stopListening('.ChatMessageReceived');
            channel.stopListening('.ChatMessagePersisted');
            channel.stopListening('.ChatReadReceiptUpdated');
            channel.stopListening('.ChatReactionUpdated');
            channel.stopListening('.ChatMessageUpdated');
            channel.stopListening('.ChatMessageDeleted');
            channel.stopListening('.ChatMessagesFetched');
            channel.stopListening('.ChatMessagesDeletedFetched');
            channel.stopListening('.ChatMessagesEditedFetched');
            channel.stopListening('.ChatFetchFailed');
            channel.stopListening('.GameSessionUpdated');
            channel.stopListening('.TypingUpdated');
            channel.stopListeningForWhisper('send-message');
            unregisterSessionCommandChannel(sessionId);
            echo.leave(`session.${sessionId}`);
            channelRef.current = null;
            subscribedSessionIdRef.current = null;
        };
    }, [connectionState, enabled, memberId, queryClient, sessionId]);
}
