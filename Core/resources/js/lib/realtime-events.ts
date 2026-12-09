import { useQueryClient } from '@tanstack/react-query';
import {
    applyReadReceiptToMessages,
    applyReactionToMessages,
    type ChatReactionUpdatedPayload,
    type ChatReadReceiptPayload,
} from '@/lib/chat-realtime-patches';
import { mergeMessagesById, mergeServerMessageFields } from '@/lib/chat-message-reply';
import { upsertInboxSnapshotItem } from '@/lib/chat-message-store';
import { ensureEphemeralStorageId, stableTempIdFromClientMessageId } from '@/lib/chat-local-message';
import { isOutboundDeliveryInFlight } from '@/lib/chat-outbound-message';
import { resolveChatMessagePersisted } from '@/lib/chat-persist-waiters';
import type { SendChatMessagePayload } from '@/lib/realtime-commands';
import type {
    ChatInboxItem,
    ChatMessage,
    ChatMessagePersistedPayload,
    ChatGameSession,
    ChatSession,
    MemberNotification,
    QuizBattleMatchStatus,
    RandomMatchState,
    TruthOrDareMatchStatus,
} from '@/types/api';
import { activeGameQueryKey } from '@/lib/chat-game-query';
import {
    markPartnerPresenceOffline,
    markPartnerPresenceOnline,
    schedulePartnerPresenceExpiry,
} from '@/lib/chat-partner-presence-expiry';

export function handleMemberNotificationReceived(
    queryClient: ReturnType<typeof useQueryClient>,
    notification: MemberNotification,
    viewerMemberId?: number,
): void {
    queryClient.setQueryData<MemberNotification[]>(['notifications', 'feed'], (prev) => {
        if (!prev) {
            return [notification];
        }

        if (prev.some((item) => item.id === notification.id)) {
            return prev.map((item) => (item.id === notification.id ? notification : item));
        }

        return [notification, ...prev];
    });

    queryClient.setQueryData<MemberNotification[]>(['notifications', 'preview'], (prev) => {
        const next = prev ?? [];
        if (next.some((item) => item.id === notification.id)) {
            return next.map((item) => (item.id === notification.id ? notification : item));
        }

        return [notification, ...next].slice(0, 8);
    });

    void queryClient.invalidateQueries({ queryKey: ['notifications'] });

    const { event_type: eventType, payload } = notification;

    if (eventType === 'MatchFound' && typeof payload.session_id === 'number') {
        void queryClient.invalidateQueries({ queryKey: ['chat-active'] });
        void queryClient.invalidateQueries({ queryKey: ['match-status'] });
        void queryClient.invalidateQueries({ queryKey: ['chat-sessions'] });
    }

    if (eventType === 'ChatMessageReceived' && typeof payload.session_id === 'number') {
        if (
            viewerMemberId != null
            && typeof payload.message_id === 'number'
            && typeof payload.sender_id === 'number'
            && payload.sender_id !== viewerMemberId
        ) {
            const inbound: ChatMessage = {
                id: payload.message_id,
                session_id: payload.session_id,
                sender_id: payload.sender_id,
                content_type:
                    typeof payload.content_type === 'string'
                        ? (payload.content_type as ChatMessage['content_type'])
                        : 'Text',
                body: typeof payload.body === 'string' ? payload.body : null,
                media_ref: typeof payload.media_ref === 'string' ? payload.media_ref : null,
                media_kind:
                    typeof payload.media_kind === 'string'
                        ? (payload.media_kind as ChatMessage['media_kind'])
                        : null,
                system_event: null,
                created_at:
                    typeof payload.created_at === 'string'
                        ? payload.created_at
                        : new Date().toISOString(),
            };

            handleChatMessageReceived(
                queryClient,
                payload.session_id,
                inbound,
                viewerMemberId,
            );
        }

        void queryClient.invalidateQueries({ queryKey: ['chat-sessions'] });
        void queryClient.invalidateQueries({ queryKey: ['chat-active'] });
    }

    if (eventType === 'TruthOrDareMatchFound' && typeof payload.session_id === 'number') {
        void queryClient.invalidateQueries({ queryKey: ['truth-or-dare-match-status'] });
        void queryClient.invalidateQueries({ queryKey: ['chat-active'] });
        void queryClient.invalidateQueries({ queryKey: ['chat-sessions'] });
    }

    if (eventType === 'GameStarted' || eventType === 'GameEnded') {
        if (typeof payload.session_id === 'number') {
            void queryClient.invalidateQueries({
                queryKey: activeGameQueryKey(payload.session_id),
            });
        }
    }
}

export function handleInboundSendMessageWhisper(
    queryClient: ReturnType<typeof useQueryClient>,
    sessionId: number,
    payload: SendChatMessagePayload,
    viewerMemberId?: number,
): void {
    const clientMessageId = payload.client_message_id;
    if (!clientMessageId || typeof payload.content_type !== 'string') {
        return;
    }

    if (isOwnOutboundWhisper(queryClient, sessionId, clientMessageId, viewerMemberId)) {
        return;
    }

    const session = queryClient.getQueryData<ChatSession>(['chat-session', sessionId]);
    const partnerId = session?.partner?.id;
    if (partnerId == null || partnerId === viewerMemberId) {
        return;
    }

    const message: ChatMessage = {
        id: stableTempIdFromClientMessageId(clientMessageId),
        session_id: sessionId,
        sender_id: partnerId,
        content_type: payload.content_type,
        body: payload.body ?? null,
        media_ref: payload.media_ref ?? null,
        media_kind: payload.media_kind ?? null,
        media_view_mode: payload.media_view_mode ?? 'Normal',
        media_view_duration_seconds: payload.media_view_duration_seconds ?? null,
        system_event: null,
        created_at: new Date().toISOString(),
        client_message_id: clientMessageId,
        reply_to_message_id: payload.reply_to_message_id ?? null,
        reply_to_client_message_id: payload.reply_to_client_message_id ?? null,
    };

    handleChatMessageReceived(queryClient, sessionId, message, viewerMemberId);
}

function isOwnOutboundWhisper(
    queryClient: ReturnType<typeof useQueryClient>,
    sessionId: number,
    clientMessageId: string,
    viewerMemberId?: number,
): boolean {
    if (isOutboundDeliveryInFlight(clientMessageId)) {
        return true;
    }

    const live = queryClient.getQueryData<{ messages: ChatMessage[]; sent: ChatMessage[] }>([
        'chat-messages-live',
        sessionId,
    ]);

    if (live?.sent?.some((row) => row.client_message_id === clientMessageId)) {
        return true;
    }

    if (viewerMemberId == null) {
        return false;
    }

    return (live?.messages ?? []).some(
        (row) =>
            row.client_message_id === clientMessageId
            && row.sender_id === viewerMemberId
            && (row.send_status === 'pending' || row.send_status === 'sent'),
    );
}

export function handleChatMessageReceived(
    queryClient: ReturnType<typeof useQueryClient>,
    sessionId: number,
    message: ChatMessage,
    viewerMemberId?: number,
): void {
    if (viewerMemberId != null && message.sender_id === viewerMemberId) {
        return;
    }

    const normalized = ensureEphemeralStorageId(message);

    queryClient.setQueryData<{ messages: ChatMessage[]; sent: ChatMessage[] } | undefined>(
        ['chat-messages-live', sessionId],
        (prev) => {
            const existing = prev?.messages ?? [];
            const withoutDuplicateClient = normalized.client_message_id
                ? existing.filter((row) => row.client_message_id !== normalized.client_message_id)
                : existing;
            return {
                messages: mergeMessagesById(withoutDuplicateClient, [normalized]),
                sent: prev?.sent ?? [],
            };
        },
    );
}

export type ChatMessagePersistedHandlers = {
    onMissingLocalRow?: (payload: ChatMessagePersistedPayload) => void;
};

export function handleChatMessagePersisted(
    queryClient: ReturnType<typeof useQueryClient>,
    sessionId: number,
    payload: ChatMessagePersistedPayload,
    handlers?: ChatMessagePersistedHandlers,
): void {
    resolveChatMessagePersisted(payload);

    queryClient.setQueryData<{ messages: ChatMessage[]; sent: ChatMessage[] } | undefined>(
        ['chat-messages-live', sessionId],
        (prev) => {
            const existing = prev?.messages ?? [];
            const matched = existing.find(
                (row) => row.client_message_id === payload.client_message_id,
            );

            if (matched) {
                const patched = existing.map((row) =>
                    row.client_message_id === payload.client_message_id
                        ? mergeServerMessageFields(row, {
                              ...row,
                              id: payload.id,
                              reply_to_message_id:
                                  payload.reply_to_message_id ?? row.reply_to_message_id,
                              reply_to: payload.reply_to ?? row.reply_to,
                              created_at: payload.created_at ?? row.created_at,
                          })
                        : row,
                );

                return {
                    messages: patched,
                    sent: prev?.sent ?? [],
                };
            }

            handlers?.onMissingLocalRow?.(payload);

            return prev ?? { messages: [], sent: [] };
        },
    );
}

export function handleChatMessageSent(
    queryClient: ReturnType<typeof useQueryClient>,
    message: ChatMessage,
): void {
    const normalized = ensureEphemeralStorageId({
        ...message,
        created_at: message.created_at ?? new Date().toISOString(),
    });

    queryClient.setQueryData<{ messages: ChatMessage[]; sent: ChatMessage[] } | undefined>(
        ['chat-messages-live', message.session_id],
        (prev) => ({
            messages: prev?.messages ?? [],
            sent: [...(prev?.sent ?? []), normalized],
        }),
    );
}

export function handleChatInboxUpdated(
    queryClient: ReturnType<typeof useQueryClient>,
    item: ChatInboxItem,
): void {
    void upsertInboxSnapshotItem(item);

    queryClient.setQueryData<{ data: ChatInboxItem[] } | undefined>(['chat-sessions'], (prev) => {
        if (!prev?.data) {
            return prev;
        }

        const exists = prev.data.some((row) => row.session_id === item.session_id);
        const data = exists
            ? prev.data.map((row) => (row.session_id === item.session_id ? item : row))
            : [item, ...prev.data];

        return { ...prev, data: [...data].sort(compareInboxRows) };
    });
}

export function handleUserPresenceUpdated(
    queryClient: ReturnType<typeof useQueryClient>,
    payload: { user_id: number; presence: ChatInboxItem['partner']['presence'] },
): void {
    if (!payload.presence) {
        return;
    }

    queryClient.setQueryData<{ data: ChatInboxItem[] } | undefined>(['chat-sessions'], (prev) => {
        if (!prev?.data) {
            return prev;
        }

        const data = prev.data.map((row) =>
            row.partner.id === payload.user_id
                ? {
                      ...row,
                      partner: {
                          ...row.partner,
                          presence: payload.presence ?? row.partner.presence,
                      },
                  }
                : row,
        );

        return { ...prev, data };
    });

    queryClient.setQueriesData<ChatSession | undefined>(
        { queryKey: ['chat-session'] },
        (session) => {
            if (!session?.partner || session.partner.id !== payload.user_id) {
                return session;
            }

            return {
                ...session,
                partner: {
                    ...session.partner,
                    presence: payload.presence ?? session.partner.presence,
                },
            };
        },
    );

    if (payload.presence.is_online) {
        markPartnerPresenceOnline(payload.user_id);
    } else {
        markPartnerPresenceOffline(payload.user_id);
    }

    schedulePartnerPresenceExpiry(queryClient, payload.user_id, payload.presence, {
        force: payload.presence.is_online === true,
    });
}

export function handleRandomMatchStatusUpdated(
    queryClient: ReturnType<typeof useQueryClient>,
    payload: {
        state: RandomMatchState;
        queue: unknown;
        session: { id: number } | null;
    },
): void {
    queryClient.setQueryData(['match-status'], payload);

    if (payload.state === 'matched' && payload.session?.id) {
        void queryClient.invalidateQueries({ queryKey: ['chat-active'] });
        void queryClient.invalidateQueries({ queryKey: ['chat-sessions'] });
    }
}

export function handleTruthOrDareMatchStatusUpdated(
    queryClient: ReturnType<typeof useQueryClient>,
    payload: TruthOrDareMatchStatus,
): void {
    queryClient.setQueryData(['truth-or-dare-match-status'], payload);

    if (payload.state === 'matched' && payload.session_id) {
        void queryClient.invalidateQueries({ queryKey: ['chat-active'] });
        void queryClient.invalidateQueries({ queryKey: ['chat-sessions'] });
    }
}

export function handleQuizBattleMatchStatusUpdated(
    queryClient: ReturnType<typeof useQueryClient>,
    payload: QuizBattleMatchStatus,
): void {
    queryClient.setQueryData(['quiz-battle-match-status'], payload);

    if (payload.status === 'matched' && payload.game_session_id) {
        void queryClient.invalidateQueries({ queryKey: ['quiz-battle-sessions'] });
        void queryClient.invalidateQueries({ queryKey: ['chat-active'] });
        void queryClient.invalidateQueries({ queryKey: ['chat-sessions'] });
    }
}

export function handleGameSessionUpdated(
    queryClient: ReturnType<typeof useQueryClient>,
    sessionId: number,
    game: ChatGameSession | null,
): void {
    const active = game && game.status === 'active' ? game : null;
    queryClient.setQueryData(activeGameQueryKey(sessionId), active);
}

function compareInboxRows(a: ChatInboxItem, b: ChatInboxItem): number {
    if (a.is_pinned !== b.is_pinned) {
        return a.is_pinned ? -1 : 1;
    }

    const aTime = a.last_message_at ? Date.parse(a.last_message_at) : 0;
    const bTime = b.last_message_at ? Date.parse(b.last_message_at) : 0;

    return bTime - aTime;
}

export function handleChatReadReceiptUpdated(
    queryClient: ReturnType<typeof useQueryClient>,
    sessionId: number,
    payload: ChatReadReceiptPayload,
    currentUserId?: number,
): void {
    queryClient.setQueryData<{ messages: ChatMessage[]; sent: ChatMessage[] } | undefined>(
        ['chat-messages-live', sessionId],
        (prev) => {
            if (!prev?.messages) {
                return prev;
            }

            const messages = applyReadReceiptToMessages(prev.messages, payload, currentUserId);

            return {
                messages,
                sent: prev.sent ?? [],
            };
        },
    );

    queryClient.setQueryData<{ data: ChatInboxItem[] } | undefined>(['chat-sessions'], (prev) => {
        if (!prev?.data) {
            return prev;
        }

        return {
            ...prev,
            data: prev.data.map((row) => {
                if (row.session_id !== sessionId) {
                    return row;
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

                return {
                    ...row,
                    unread_count: 0,
                };
            }),
        };
    });
}

export function handleChatReactionUpdated(
    queryClient: ReturnType<typeof useQueryClient>,
    sessionId: number,
    payload: ChatReactionUpdatedPayload & {
        last_message_reactions_summary?: ChatInboxItem['last_message_reactions_summary'];
    },
    currentUserId?: number,
): void {
    queryClient.setQueryData<{ messages: ChatMessage[]; sent: ChatMessage[] } | undefined>(
        ['chat-messages-live', sessionId],
        (prev) => {
            if (!prev?.messages) {
                return prev;
            }

            const messages = applyReactionToMessages(prev.messages, payload, currentUserId);

            return {
                messages,
                sent: prev.sent ?? [],
            };
        },
    );

    if (payload.last_message_reactions_summary) {
        queryClient.setQueryData<{ data: ChatInboxItem[] } | undefined>(['chat-sessions'], (prev) => {
            if (!prev?.data) {
                return prev;
            }

            return {
                ...prev,
                data: prev.data.map((row) =>
                    row.session_id === sessionId && row.last_message_id === payload.message_id
                        ? {
                              ...row,
                              last_message_reactions_summary: payload.last_message_reactions_summary!,
                          }
                        : row,
                ),
            };
        });
    }
}

export function handleChatMessageUpdated(
    queryClient: ReturnType<typeof useQueryClient>,
    sessionId: number,
    payload: { viewer_user_id: number; message: ChatMessage },
    currentUserId?: number,
): void {
    if (currentUserId != null && payload.viewer_user_id !== currentUserId) {
        return;
    }

    queryClient.setQueryData<{ messages: ChatMessage[]; sent: ChatMessage[] } | undefined>(
        ['chat-messages-live', sessionId],
        (prev) => {
            const existing = prev?.messages ?? [];
            return {
                messages: mergeMessagesById(existing, [payload.message]),
                sent: prev?.sent ?? [],
            };
        },
    );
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

export function stripReplyToDeletedParent(
    messages: ChatMessage[],
    deleted: { message_id?: number | null; client_message_id?: string | null },
): ChatMessage[] {
    return messages.map((message) => {
        const replyId = message.reply_to?.id ?? message.reply_to_message_id ?? null;
        const parentGone =
            (deleted.message_id != null &&
                deleted.message_id > 0 &&
                replyId === deleted.message_id) ||
            (deleted.client_message_id != null &&
                message.reply_to &&
                'client_message_id' in message.reply_to &&
                (message.reply_to as { client_message_id?: string }).client_message_id ===
                    deleted.client_message_id);

        if (!parentGone) {
            return message;
        }

        return {
            ...message,
            reply_to: null,
            reply_to_message_id: null,
        };
    });
}

export function handleChatMessageDeleted(
    queryClient: ReturnType<typeof useQueryClient>,
    sessionId: number,
    payload: import('@/types/api').ChatMessageDeletedPayload,
): void {
    queryClient.setQueryData<{ messages: ChatMessage[]; sent: ChatMessage[] } | undefined>(
        ['chat-messages-live', sessionId],
        (prev) => {
            if (!prev) {
                return prev;
            }

            const filterOut = (rows: ChatMessage[]) =>
                rows.filter((row) => !matchesDeletedMessage(row, payload));

            return {
                messages: stripReplyToDeletedParent(filterOut(prev.messages), payload),
                sent: filterOut(prev.sent),
            };
        },
    );
}
