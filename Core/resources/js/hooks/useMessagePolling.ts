import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { chatApi } from '@/api/chat';
import { useSessionRealtime, type SessionRealtimeCallbacks } from '@/hooks/useSessionRealtime';
import { useRealtimeOptional } from '@/providers/RealtimeProvider';
import {
    applyReadReceiptToMessages,
    applyReactionToMessages,
    type ChatReactionUpdatedPayload,
    type ChatReadReceiptPayload,
} from '@/lib/chat-realtime-patches';
import {
    findLocalByClientId,
    mergeMessagesById,
    upsertLocalMessage,
} from '@/lib/chat-message-reply';
import {
    hydrateSessionMessages,
    markOutboxFailed,
    rebindMessageByClientId,
    removeOutbox,
    removeDeletedMessages,
    getDeletedSinceMs,
    setDeletedSinceMs,
    getEditedSinceMs,
    setEditedSinceMs,
    syncEntryWindow,
    syncSessionMessages,
} from '@/lib/chat-message-store';
import {
    acknowledgeSentInList,
    chatMessageFromPersistedPayload,
} from '@/lib/chat-outbound-message';
import { ensureEphemeralStorageId } from '@/lib/chat-local-message';
import {
    matchesDeletedMessage,
    stripReplyToDeletedParent,
} from '@/lib/realtime-events';
import { deleteChatMessage, editChatMessage } from '@/lib/realtime-commands';
import type { ChatMessage, ChatMessageDeletedPayload, ChatMessagePersistedPayload } from '@/types/api';

const PER_PAGE = 20;
const DELETE_ANIMATION_MS = 280;

export type ChatSyncPhase = 'idle' | 'hydrating' | 'syncing' | 'ready';

function serverIds(messages: ChatMessage[]): number[] {
    return messages.filter((m) => m.id != null && m.id > 0).map((m) => m.id as number);
}

function deletionKey(ref: {
    message_id?: number | null;
    client_message_id?: string | null;
    id?: number | null;
    clientMessageId?: string | null;
}): string | null {
    if (ref.client_message_id) {
        return `c:${ref.client_message_id}`;
    }
    if (ref.clientMessageId) {
        return `c:${ref.clientMessageId}`;
    }
    if (ref.message_id != null && ref.message_id > 0) {
        return `i:${ref.message_id}`;
    }
    if (ref.id != null && ref.id > 0) {
        return `i:${ref.id}`;
    }
    return null;
}

export function useMessagePolling(
    sessionId: number | null,
    memberId: number | undefined,
    pollingEnabled = true,
    extraRealtimeCallbacks?: SessionRealtimeCallbacks,
) {
    const [allMessages, setAllMessages] = useState<ChatMessage[]>([]);
    const [hasMore, setHasMore] = useState(false);
    const [loadingMore, setLoadingMore] = useState(false);
    const [hydrated, setHydrated] = useState(false);
    const [syncPhase, setSyncPhase] = useState<ChatSyncPhase>('idle');
    const [deletingKeys, setDeletingKeys] = useState<Set<string>>(() => new Set());
    const initializedRef = useRef(false);
    const latestIdRef = useRef<number | null>(null);
    const prevSessionIdRef = useRef<number | null>(null);
    const processedSentCountRef = useRef(0);
    const allMessagesRef = useRef<ChatMessage[]>([]);
    const entrySyncGenerationRef = useRef(0);
    const runEntrySyncRef = useRef<(() => Promise<void>) | null>(null);
    const sessionSubscribedOnceRef = useRef(false);

    const queryClient = useQueryClient();
    const realtime = useRealtimeOptional();
    const wsConnected = realtime?.isConnected ?? false;
    const connectionState = realtime?.connectionState ?? 'disconnected';

    const persistMessages = useCallback((messages: ChatMessage[], sid: number) => {
        if (messages.length === 0) {
            return;
        }
        void syncSessionMessages(sid, messages);
    }, []);

    const handleReadReceipt = useCallback(
        (payload: ChatReadReceiptPayload) => {
            if (memberId == null) {
                return;
            }
            setAllMessages((prev) => {
                const next = applyReadReceiptToMessages(prev, payload, memberId);
                if (sessionId) {
                    persistMessages(next, sessionId);
                }
                return next;
            });
        },
        [memberId, persistMessages, sessionId],
    );

    const handleReaction = useCallback(
        (payload: ChatReactionUpdatedPayload) => {
            setAllMessages((prev) => {
                const next = applyReactionToMessages(prev, payload, memberId);
                if (sessionId) {
                    persistMessages(next, sessionId);
                }
                return next;
            });
        },
        [memberId, persistMessages, sessionId],
    );

    const finalizeMessageDeleted = useCallback(
        (payload: {
            message_id?: number | null;
            client_message_id?: string | null;
        }) => {
            if (!sessionId) {
                return;
            }

            setAllMessages((prev) => {
                const filtered = prev.filter((row) => !matchesDeletedMessage(row, payload));
                const next = stripReplyToDeletedParent(filtered, payload);
                persistMessages(next, sessionId);
                return next;
            });

            void removeDeletedMessages(sessionId, [payload]);
        },
        [persistMessages, sessionId],
    );

    const applyMessageDeleted = useCallback(
        (payload: {
            message_id?: number | null;
            client_message_id?: string | null;
        }) => {
            const key = deletionKey(payload);
            if (key) {
                setDeletingKeys((prev) => {
                    if (prev.has(key)) {
                        return prev;
                    }
                    const next = new Set(prev);
                    next.add(key);
                    return next;
                });
            }

            window.setTimeout(() => {
                finalizeMessageDeleted(payload);
                if (key) {
                    setDeletingKeys((prev) => {
                        if (!prev.has(key)) {
                            return prev;
                        }
                        const next = new Set(prev);
                        next.delete(key);
                        return next;
                    });
                }
            }, DELETE_ANIMATION_MS);
        },
        [finalizeMessageDeleted],
    );

    const handleChatMessageDeleted = useCallback(
        (payload: ChatMessageDeletedPayload) => {
            applyMessageDeleted(payload);
        },
        [applyMessageDeleted],
    );

    const deleteMessage = useCallback(
        async (message: ChatMessage) => {
            if (!sessionId) {
                return;
            }

            applyMessageDeleted({
                message_id: message.id,
                client_message_id: message.client_message_id ?? null,
            });

            if (message.client_message_id) {
                void removeOutbox(message.client_message_id);
            }

            try {
                await deleteChatMessage(
                    sessionId,
                    {
                        messageId: message.id,
                        clientMessageId: message.client_message_id,
                    },
                    wsConnected,
                );
            } catch {
                // Optimistic remove already applied; live event / deleted sync will converge.
            }
        },
        [applyMessageDeleted, sessionId, wsConnected],
    );

    const applyMessageEdited = useCallback(
        (edit: {
            message_id?: number | null;
            client_message_id?: string | null;
            body: string;
            edited_at?: string | null;
            edited_at_ms?: number;
        }) => {
            const editedAt =
                edit.edited_at ??
                (edit.edited_at_ms != null
                    ? new Date(edit.edited_at_ms).toISOString()
                    : new Date().toISOString());

            setAllMessages((prev) => {
                let changed = false;
                const next = prev.map((message) => {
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
                    return prev;
                }

                const withReplyQuotes = next.map((message) => {
                    if (!message.reply_to) {
                        return message;
                    }
                    const parent = next.find(
                        (row) =>
                            (message.reply_to_message_id != null &&
                                row.id === message.reply_to_message_id) ||
                            (message.reply_to?.id != null && row.id === message.reply_to.id),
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

                if (sessionId) {
                    persistMessages(withReplyQuotes, sessionId);
                }

                return withReplyQuotes;
            });
        },
        [persistMessages, sessionId],
    );

    const editMessage = useCallback(
        async (message: ChatMessage, body: string) => {
            if (!sessionId) {
                return;
            }

            applyMessageEdited({
                message_id: message.id,
                client_message_id: message.client_message_id ?? null,
                body,
                edited_at: new Date().toISOString(),
            });

            try {
                await editChatMessage(
                    sessionId,
                    {
                        messageId: message.id,
                        clientMessageId: message.client_message_id,
                        body,
                    },
                    wsConnected,
                );
            } catch {
                // Optimistic edit already applied; live Updated / edited sync will converge.
            }
        },
        [applyMessageEdited, sessionId, wsConnected],
    );

    const runDeletedSync = useCallback(async () => {
        if (!sessionId || !pollingEnabled || !wsConnected) {
            return;
        }

        try {
            const since = await getDeletedSinceMs(sessionId);
            const payload = await chatApi.fetchDeletedMessagesPreferWs(sessionId, since, wsConnected);
            if (!payload || payload.deletions.length === 0) {
                if (payload && payload.next_since > since) {
                    await setDeletedSinceMs(sessionId, payload.next_since);
                }
                return;
            }

            for (const deletion of payload.deletions) {
                applyMessageDeleted(deletion);
            }

            await setDeletedSinceMs(sessionId, payload.next_since);
        } catch {
            // Missed deletes are retried on next open/reconnect.
        }
    }, [applyMessageDeleted, pollingEnabled, sessionId, wsConnected]);

    const runEditedSync = useCallback(async () => {
        if (!sessionId || !pollingEnabled || !wsConnected) {
            return;
        }

        try {
            const since = await getEditedSinceMs(sessionId);
            const payload = await chatApi.fetchEditedMessagesPreferWs(sessionId, since, wsConnected);
            if (!payload || payload.edits.length === 0) {
                if (payload && payload.next_since > since) {
                    await setEditedSinceMs(sessionId, payload.next_since);
                }
                return;
            }

            for (const edit of payload.edits) {
                applyMessageEdited(edit);
            }

            await setEditedSinceMs(sessionId, payload.next_since);
        } catch {
            // Missed edits are retried on next open/reconnect.
        }
    }, [applyMessageEdited, pollingEnabled, sessionId, wsConnected]);

    const applyPersistedToStore = useCallback(
        (payload: ChatMessagePersistedPayload) => {
            if (!sessionId) {
                return;
            }

            const local = findLocalByClientId(allMessagesRef.current, payload.client_message_id);
            if (!local) {
                void runEntrySyncRef.current?.();
                return;
            }

            const merged: ChatMessage = {
                ...chatMessageFromPersistedPayload(local, payload),
                send_status: local.send_status === 'sent' ? 'sent' : local.send_status,
                send_error: null,
            };

            setAllMessages((prev) => {
                const next = upsertLocalMessage(
                    prev.filter(
                        (m) =>
                            m.id !== local.id
                            && m.client_message_id !== payload.client_message_id,
                    ),
                    merged,
                );

                if (merged.id > 0) {
                    void rebindMessageByClientId(sessionId, payload.client_message_id, merged);
                    if (local.send_status === 'pending' || local.send_status === 'sent') {
                        void removeOutbox(payload.client_message_id);
                    }
                } else {
                    persistMessages(next, sessionId);
                }

                return next;
            });
        },
        [persistMessages, sessionId],
    );

    useSessionRealtime(sessionId, pollingEnabled, {
        onReadReceipt: handleReadReceipt,
        onReaction: handleReaction,
        onSessionSubscribed: () => {
            if (!sessionSubscribedOnceRef.current) {
                sessionSubscribedOnceRef.current = true;
                return;
            }

            void runEntrySyncRef.current?.();
        },
        onChatMessagePersisted: applyPersistedToStore,
        onChatMessageDeleted: handleChatMessageDeleted,
        onTypingUpdated: extraRealtimeCallbacks?.onTypingUpdated,
        onPartnerMessage: extraRealtimeCallbacks?.onPartnerMessage,
    }, connectionState);

    const { data: liveData } = useQuery({
        queryKey: ['chat-messages-live', sessionId],
        queryFn: () => ({ messages: [] as ChatMessage[], sent: [] as ChatMessage[] }),
        enabled: !!sessionId && wsConnected,
        staleTime: Infinity,
        refetchOnWindowFocus: false,
        initialData: { messages: [], sent: [] },
    });

    useEffect(() => {
        const liveMessages = liveData.messages ?? [];
        if (!sessionId || liveMessages.length === 0) {
            return;
        }

        setAllMessages((prev) => {
            const normalizedLive = liveMessages.map(ensureEphemeralStorageId);
            const next = mergeMessagesById(prev, normalizedLive);

            for (const live of normalizedLive) {
                if (!live.client_message_id) {
                    continue;
                }

                const row = next.find((m) => m.client_message_id === live.client_message_id);
                if (!row) {
                    continue;
                }

                const hadEphemeral = prev.some(
                    (m) =>
                        m.client_message_id === live.client_message_id
                        && (m.id == null || m.id <= 0),
                );

                if (hadEphemeral && row.id > 0) {
                    void rebindMessageByClientId(sessionId, live.client_message_id, row);
                }
            }

            persistMessages(next, sessionId);
            return next;
        });
    }, [liveData.messages, sessionId, persistMessages]);

    useEffect(() => {
        const liveSent = liveData.sent ?? [];
        if (!sessionId || liveSent.length === 0) {
            return;
        }

        const pendingSent = liveSent.slice(processedSentCountRef.current);
        processedSentCountRef.current = liveSent.length;

        if (pendingSent.length === 0) {
            return;
        }

        setAllMessages((prev) => {
            const next = pendingSent.reduce((acc, sent) => acknowledgeSentInList(acc, sent), prev);
            persistMessages(next, sessionId);
            return next;
        });
    }, [liveData.sent, sessionId, persistMessages]);

    useEffect(() => {
        if (allMessages.length === 0) {
            latestIdRef.current = null;
            return;
        }
        const ids = serverIds(allMessages);
        if (ids.length === 0) {
            return;
        }
        latestIdRef.current = Math.max(...ids);
    }, [allMessages]);

    allMessagesRef.current = allMessages;

    useEffect(() => {
        if (!sessionId) {
            setHydrated(false);
            setSyncPhase('idle');
            return;
        }

        let cancelled = false;
        setHydrated(false);
        setSyncPhase('hydrating');

        void (async () => {
            const cached = await hydrateSessionMessages(sessionId);
            if (cancelled) {
                return;
            }
            if (cached.length > 0) {
                setAllMessages(mergeMessagesById([], cached));
                const ids = serverIds(cached);
                if (ids.length > 0) {
                    latestIdRef.current = Math.max(...ids);
                    initializedRef.current = true;
                }
            }
            setHydrated(true);
        })();

        return () => {
            cancelled = true;
        };
    }, [sessionId]);

    const runEntrySync = useCallback(async () => {
        if (!sessionId || !pollingEnabled) {
            return;
        }

        const generation = ++entrySyncGenerationRef.current;
        setSyncPhase('syncing');

        // Missed deletes/edits: parallel, must not keep "Updating…" pending.
        void runDeletedSync();
        void runEditedSync();

        try {
            const page = await chatApi.listMessagesPreferWs(
                sessionId,
                { page: 1, perPage: PER_PAGE },
                wsConnected,
            );
            if (generation !== entrySyncGenerationRef.current) {
                return;
            }

            const incoming = [...page.data].reverse();
            await syncEntryWindow(sessionId, incoming);

            setAllMessages((prev) => {
                const next = mergeMessagesById(prev, incoming);
                initializedRef.current = true;
                return next;
            });
            setHasMore(!!page.links.next);
            setSyncPhase('ready');
        } catch {
            if (generation === entrySyncGenerationRef.current) {
                setSyncPhase('ready');
            }
        }
    }, [pollingEnabled, runDeletedSync, runEditedSync, sessionId, wsConnected]);

    runEntrySyncRef.current = runEntrySync;

    useEffect(() => {
        if (prevSessionIdRef.current !== sessionId) {
            const previousId = prevSessionIdRef.current;
            if (previousId != null) {
                queryClient.setQueryData(['chat-messages-live', previousId], { messages: [], sent: [] });
            }

            prevSessionIdRef.current = sessionId;
            initializedRef.current = false;
            latestIdRef.current = null;
            setAllMessages([]);
            setHasMore(false);
            processedSentCountRef.current = 0;
            entrySyncGenerationRef.current += 1;
            sessionSubscribedOnceRef.current = false;
        }

        if (!sessionId) {
            setAllMessages([]);
            initializedRef.current = false;
            latestIdRef.current = null;
            setHasMore(false);
            prevSessionIdRef.current = null;
            processedSentCountRef.current = 0;
            return;
        }
    }, [sessionId, queryClient]);

    useEffect(() => {
        if (!sessionId || !hydrated || !pollingEnabled) {
            return;
        }

        void runEntrySync();
    }, [hydrated, pollingEnabled, runEntrySync, sessionId]);

    const loadOlder = useCallback(async (): Promise<number> => {
        if (!sessionId || loadingMore || !hasMore) return 0;
        const ids = serverIds(allMessages);
        const minId = ids.length > 0 ? Math.min(...ids) : null;
        if (minId == null) return 0;

        setLoadingMore(true);
        try {
            const page = await chatApi.listMessagesPreferWs(
                sessionId,
                { beforeId: minId, perPage: PER_PAGE },
                wsConnected,
            );
            const older = [...page.data].reverse();
            const existingIds = new Set(allMessages.map((m) => m.id));
            const unique = older.filter((m) => !existingIds.has(m.id));
            if (unique.length === 0) {
                setHasMore(false);
                return 0;
            }
            setHasMore(page.data.length >= PER_PAGE);
            setAllMessages((prev) => {
                const next = mergeMessagesById(prev, unique);
                persistMessages(next, sessionId);
                return next;
            });
            return unique.length;
        } finally {
            setLoadingMore(false);
        }
    }, [sessionId, loadingMore, hasMore, allMessages, persistMessages, wsConnected]);

    const enqueuePending = useCallback((message: ChatMessage) => {
        setAllMessages((prev) => {
            const next = upsertLocalMessage(prev, message);
            if (sessionId) {
                persistMessages(next, sessionId);
            }
            return next;
        });
    }, [persistMessages, sessionId]);

    const bindServerMessage = useCallback((clientMessageId: string, serverMessage: ChatMessage) => {
        setAllMessages((prev) => {
            const local = findLocalByClientId(prev, clientMessageId);
            const existing = local ?? prev.find((m) => m.id === serverMessage.id);
            const alreadySent = existing?.send_status === 'sent';

            let reboundRow: ChatMessage | null = null;
            let next: ChatMessage[];

            if (!local) {
                reboundRow = {
                    ...serverMessage,
                    client_message_id: clientMessageId,
                    send_status: alreadySent ? 'sent' : 'pending',
                    read_state: alreadySent
                        ? (serverMessage.read_state ?? existing?.read_state ?? 'sent')
                        : undefined,
                };
                next = mergeMessagesById(prev, [reboundRow]);
            } else {
                reboundRow = {
                    ...serverMessage,
                    client_message_id: clientMessageId,
                    send_status: alreadySent ? 'sent' : 'pending',
                    send_error: null,
                    read_state: alreadySent
                        ? (serverMessage.read_state ?? existing?.read_state ?? 'sent')
                        : undefined,
                };
                next = upsertLocalMessage(
                    prev.filter((m) => m.id !== local.id),
                    reboundRow,
                );
            }

            if (sessionId && reboundRow && reboundRow.id > 0) {
                void rebindMessageByClientId(sessionId, clientMessageId, reboundRow);
            } else if (sessionId) {
                persistMessages(next, sessionId);
            }

            return next;
        });
    }, [persistMessages, sessionId]);

    const acknowledgeSent = useCallback((serverMessage: ChatMessage, clientMessageId?: string) => {
        setAllMessages((prev) => {
            const next = acknowledgeSentInList(prev, serverMessage, clientMessageId);
            if (sessionId) {
                persistMessages(next, sessionId);
            }
            return next;
        });
    }, [persistMessages, sessionId]);

    const acknowledgeSentIfPending = useCallback(
        (serverMessage: ChatMessage, clientMessageId?: string) => {
            setAllMessages((prev) => {
                const resolvedClientId = clientMessageId ?? serverMessage.client_message_id;
                const local = resolvedClientId ? findLocalByClientId(prev, resolvedClientId) : undefined;
                const existing = local ?? prev.find((m) => m.id === serverMessage.id);
                if (existing?.send_status !== 'pending') {
                    return prev;
                }
                const next = acknowledgeSentInList(prev, serverMessage, clientMessageId);
                if (sessionId) {
                    persistMessages(next, sessionId);
                }
                return next;
            });
        },
        [persistMessages, sessionId],
    );

    const markFailed = useCallback(
        (clientMessageId: string, error?: string | null) => {
            setAllMessages((prev) => {
                const next = prev.map((m) =>
                    m.client_message_id === clientMessageId
                        ? { ...m, send_status: 'failed' as const, send_error: error ?? null }
                        : m,
                );
                if (sessionId) {
                    persistMessages(next, sessionId);
                }
                return next;
            });
            void markOutboxFailed(clientMessageId, error);
        },
        [persistMessages, sessionId],
    );

    const markPending = useCallback((clientMessageId: string) => {
        setAllMessages((prev) =>
            prev.map((m) =>
                m.client_message_id === clientMessageId
                    ? { ...m, send_status: 'pending' as const, send_error: null }
                    : m,
            ),
        );
    }, []);

    const appendOptimistic = useCallback((message: ChatMessage) => {
        setAllMessages((prev) => {
            const next = mergeMessagesById(prev, [message]);
            if (sessionId) {
                persistMessages(next, sessionId);
            }
            return next;
        });
    }, [persistMessages, sessionId]);

    const patchMessage = useCallback((message: ChatMessage) => {
        setAllMessages((prev) => {
            const next = mergeMessagesById(prev, [message]);
            if (sessionId) {
                persistMessages(next, sessionId);
            }
            return next;
        });
    }, [persistMessages, sessionId]);

    const mergeMediaUrls = useCallback(
        (urlMap: Record<string, { media_url: string | null; thumbnail_url: string | null }>) => {
            setAllMessages((prev) => {
                const updates: ChatMessage[] = [];

                for (const message of prev) {
                    const ref = message.media_ref;
                    if (!ref || !(ref in urlMap)) {
                        continue;
                    }

                    const entry = urlMap[ref];
                    const nextMediaUrl = entry.media_url ?? message.media_url ?? null;
                    const nextThumbnailUrl = entry.thumbnail_url ?? message.thumbnail_url ?? null;

                    if (
                        nextMediaUrl === (message.media_url ?? null) &&
                        nextThumbnailUrl === (message.thumbnail_url ?? null)
                    ) {
                        continue;
                    }

                    updates.push({
                        ...message,
                        media_url: nextMediaUrl,
                        thumbnail_url: nextThumbnailUrl,
                    });
                }

                if (updates.length === 0) {
                    return prev;
                }

                const next = mergeMessagesById(prev, updates);
                if (sessionId) {
                    persistMessages(next, sessionId);
                }

                return next;
            });
        },
        [persistMessages, sessionId],
    );

    const messagesWithOwnership = useMemo(
        () =>
            allMessages.map((m) => ({
                ...m,
                isOwn: m.sender_id === memberId,
            })),
        [allMessages, memberId],
    );

    const isEntrySyncing = syncPhase === 'syncing';

    return {
        messages: messagesWithOwnership,
        isFetching: isEntrySyncing,
        hasMore,
        loadingMore,
        loadOlder,
        enqueuePending,
        bindServerMessage,
        acknowledgeSent,
        acknowledgeSentIfPending,
        markFailed,
        markPending,
        appendOptimistic,
        patchMessage,
        mergeMediaUrls,
        refetch: runEntrySync,
        wsConnected,
        syncPhase,
        isEntrySyncing,
        deletingKeys,
        deleteMessage,
        editMessage,
    };
}

