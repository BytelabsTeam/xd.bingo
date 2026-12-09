import {
    createContext,
    useCallback,
    useContext,
    useEffect,
    useMemo,
    useRef,
    useState,
    type ReactNode,
} from 'react';
import {
    bindEchoConnectionHandlers,
    connectEcho,
    disconnectEcho,
    getEcho,
    type RealtimeConnectionState,
} from '@/lib/echo';
import {
    handleChatInboxUpdated,
    handleChatMessageSent,
    handleMemberNotificationReceived,
    handleQuizBattleMatchStatusUpdated,
    handleRandomMatchStatusUpdated,
    handleTruthOrDareMatchStatusUpdated,
    handleUserPresenceUpdated,
} from '@/lib/realtime-events';
import {
    registerUserCommandChannel,
    sendPresenceHeartbeat,
    unregisterUserCommandChannel,
} from '@/lib/realtime-commands';
import {
    settleFetchFailure,
    settleFetchSuccess,
    settleMemberRpcFailure,
    type ChatFetchFailedPayload,
    type ChatInboxFetchedPayload,
    type MemberBootstrapSliceFetchedPayload,
    type MemberRpcFailedPayload,
    type MemberRpcSucceededPayload,
} from '@/lib/realtime-fetch';
import { setMemberRpcReady } from '@/lib/member-rpc-ready';
import { useAuth } from '@/hooks/useAuth';
import { useQueryClient } from '@tanstack/react-query';
import { settleAiMatchListUpdated } from '@/api/ai-match';
import type {
    AiMatchList,
    ChatInboxItem,
    ChatMessage,
    MemberNotification,
    QuizBattleMatchStatus,
    RandomMatchStatus,
    TruthOrDareMatchStatus,
} from '@/types/api';

interface RealtimeContextValue {
    connectionState: RealtimeConnectionState;
    isConnected: boolean;
    isReconnecting: boolean;
    reconnectAttempt: number;
}

const RealtimeContext = createContext<RealtimeContextValue | null>(null);

export function RealtimeProvider({ children }: { children: ReactNode }) {
    const { member, isAuthenticated } = useAuth();
    const queryClient = useQueryClient();
    const [connectionState, setConnectionState] = useState<RealtimeConnectionState>('disconnected');
    const [reconnectAttempt, setReconnectAttempt] = useState(0);
    const unbindRef = useRef<(() => void) | null>(null);
    const channelRef = useRef<ReturnType<NonNullable<ReturnType<typeof getEcho>>['private']> | null>(
        null,
    );
    const subscribedMemberIdRef = useRef<number | null>(null);
    const activeRef = useRef(false);
    const previousStateRef = useRef<RealtimeConnectionState>('disconnected');
    const heartbeatIntervalRef = useRef<ReturnType<typeof setInterval> | null>(null);

    const stopHeartbeat = useCallback(() => {
        if (heartbeatIntervalRef.current) {
            window.clearInterval(heartbeatIntervalRef.current);
            heartbeatIntervalRef.current = null;
        }
    }, []);

    const startHeartbeat = useCallback(() => {
        stopHeartbeat();
        sendPresenceHeartbeat(true);
        heartbeatIntervalRef.current = window.setInterval(() => {
            sendPresenceHeartbeat(true);
        }, 20_000);
    }, [stopHeartbeat]);

    const teardown = useCallback(() => {
        activeRef.current = false;
        setMemberRpcReady(false);
        unbindRef.current?.();
        unbindRef.current = null;
        channelRef.current?.stopListening('.MemberNotificationReceived');
        channelRef.current?.stopListening('.ChatInboxUpdated');
        channelRef.current?.stopListening('.ChatInboxFetched');
        channelRef.current?.stopListening('.ChatFetchFailed');
        channelRef.current?.stopListening('.MemberRpcSucceeded');
        channelRef.current?.stopListening('.MemberRpcFailed');
        channelRef.current?.stopListening('.MemberBootstrapSliceFetched');
        channelRef.current?.stopListening('.AiMatchListUpdated');
        channelRef.current?.stopListening('.RandomMatchStatusUpdated');
        channelRef.current?.stopListening('.TruthOrDareMatchStatusUpdated');
        channelRef.current?.stopListening('.QuizBattleMatchStatusUpdated');
        channelRef.current?.stopListening('.ChatMessageSent');
        channelRef.current?.stopListening('.UserPresenceUpdated');
        unregisterUserCommandChannel();
        channelRef.current = null;
        subscribedMemberIdRef.current = null;
        previousStateRef.current = 'disconnected';
        stopHeartbeat();
        disconnectEcho();
        setConnectionState('disconnected');
        setReconnectAttempt(0);
    }, [stopHeartbeat]);

    const subscribeUserChannel = useCallback(
        (memberId: number) => {
            if (subscribedMemberIdRef.current === memberId && channelRef.current) {
                return;
            }

            const echo = getEcho();
            if (!echo) {
                return;
            }

            stopHeartbeat();
            channelRef.current?.stopListening('.MemberNotificationReceived');
            channelRef.current?.stopListening('.ChatInboxUpdated');
            channelRef.current?.stopListening('.ChatInboxFetched');
            channelRef.current?.stopListening('.ChatFetchFailed');
            channelRef.current?.stopListening('.MemberRpcSucceeded');
            channelRef.current?.stopListening('.MemberRpcFailed');
            channelRef.current?.stopListening('.MemberBootstrapSliceFetched');
            channelRef.current?.stopListening('.AiMatchListUpdated');
            channelRef.current?.stopListening('.RandomMatchStatusUpdated');
            channelRef.current?.stopListening('.TruthOrDareMatchStatusUpdated');
            channelRef.current?.stopListening('.QuizBattleMatchStatusUpdated');
            channelRef.current?.stopListening('.ChatMessageSent');
            channelRef.current?.stopListening('.UserPresenceUpdated');

            const channel = echo.private(`user.${memberId}`);
            channelRef.current = channel;
            subscribedMemberIdRef.current = memberId;
            registerUserCommandChannel(channel);

            channel.subscribed(() => {
                if (subscribedMemberIdRef.current === memberId) {
                    startHeartbeat();
                    setMemberRpcReady(true);
                }
            });

            channel.listen('.MemberNotificationReceived', (notification: MemberNotification) => {
                handleMemberNotificationReceived(queryClient, notification, memberId);
            });

            channel.listen('.ChatInboxUpdated', (item: ChatInboxItem) => {
                handleChatInboxUpdated(queryClient, item);
            });

            channel.listen('.ChatInboxFetched', (payload: ChatInboxFetchedPayload) => {
                settleFetchSuccess(payload.request_id, payload);
            });

            channel.listen('.ChatFetchFailed', (payload: ChatFetchFailedPayload) => {
                settleFetchFailure(payload);
            });

            channel.listen('.MemberRpcSucceeded', (payload: MemberRpcSucceededPayload) => {
                settleFetchSuccess(payload.request_id, payload);
            });

            channel.listen('.MemberRpcFailed', (payload: MemberRpcFailedPayload) => {
                settleMemberRpcFailure(payload);
            });

            channel.listen('.MemberBootstrapSliceFetched', (payload: MemberBootstrapSliceFetchedPayload) => {
                settleFetchSuccess(payload.request_id, payload);
            });

            channel.listen('.AiMatchListUpdated', (payload: AiMatchList) => {
                settleAiMatchListUpdated(payload);
            });

            channel.listen('.RandomMatchStatusUpdated', (payload: RandomMatchStatus) => {
                handleRandomMatchStatusUpdated(queryClient, payload);
            });

            channel.listen('.TruthOrDareMatchStatusUpdated', (payload: TruthOrDareMatchStatus) => {
                handleTruthOrDareMatchStatusUpdated(queryClient, payload);
            });

            channel.listen('.QuizBattleMatchStatusUpdated', (payload: QuizBattleMatchStatus) => {
                handleQuizBattleMatchStatusUpdated(queryClient, payload);
            });

            channel.listen('.ChatMessageSent', (message: ChatMessage) => {
                handleChatMessageSent(queryClient, message);
            });

            channel.listen(
                '.UserPresenceUpdated',
                (payload: { user_id: number; presence: import('@/types/api').PartnerPresence }) => {
                    handleUserPresenceUpdated(queryClient, payload);
                },
            );
        },
        [queryClient, startHeartbeat, stopHeartbeat],
    );

    const establishConnection = useCallback(() => {
        if (!member?.id) {
            return;
        }

        try {
            const echo = connectEcho();
            unbindRef.current?.();
            unbindRef.current = bindEchoConnectionHandlers(echo, (state) => {
                if (!activeRef.current) {
                    return;
                }

                if (
                    (state === 'reconnecting' || state === 'connecting')
                    && previousStateRef.current === 'connected'
                ) {
                    setReconnectAttempt((attempt) => attempt + 1);
                }

                if (state === 'connected') {
                    setReconnectAttempt(0);
                    subscribeUserChannel(member.id);
                } else {
                    setMemberRpcReady(false);
                }

                previousStateRef.current = state;
                setConnectionState(state);
            });
        } catch {
            setConnectionState('disconnected');
        }
    }, [member?.id, subscribeUserChannel]);

    useEffect(() => {
        if (!isAuthenticated || !member?.id) {
            teardown();
            return;
        }

        if (!import.meta.env.VITE_REVERB_APP_KEY) {
            return;
        }

        activeRef.current = true;
        establishConnection();

        return () => {
            teardown();
        };
    }, [isAuthenticated, member?.id, establishConnection, teardown]);

    const value = useMemo(
        () => ({
            connectionState,
            isConnected: connectionState === 'connected',
            isReconnecting:
                connectionState === 'connecting' || connectionState === 'reconnecting',
            reconnectAttempt,
        }),
        [connectionState, reconnectAttempt],
    );

    return <RealtimeContext.Provider value={value}>{children}</RealtimeContext.Provider>;
}

export function useRealtime() {
    const ctx = useContext(RealtimeContext);
    if (!ctx) {
        throw new Error('useRealtime must be used within RealtimeProvider');
    }

    return ctx;
}

export function useRealtimeOptional() {
    return useContext(RealtimeContext);
}
