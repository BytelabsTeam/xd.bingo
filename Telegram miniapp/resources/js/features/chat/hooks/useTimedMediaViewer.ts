import { useCallback, useEffect, useRef, useState } from 'react';
import { chatApi } from '../api';
import { hasServerId } from '../lib/messages';
import { useChatStore } from '../state/chatStore';
import type { ChatMessage } from '../types';
import { hasSessionChannel, isRealtimeConnected, whisperMediaView } from '../controllers/realtimeController';

interface TimedViewerState {
    activeMessage: ChatMessage | null;
    remaining: number;
    loading: boolean;
    open: (message: ChatMessage) => void;
    close: () => void;
}

/**
 * Drives view-once / timed-countdown media for the RECIPIENT.
 * Contract 2.13: prefer session whispers; REST open only when WS is down.
 */
export function useTimedMediaViewer(): TimedViewerState {
    const [activeMessage, setActiveMessage] = useState<ChatMessage | null>(null);
    const [remaining, setRemaining] = useState(0);
    const [loading, setLoading] = useState(false);
    const openedAtRef = useRef<number>(0);
    const timerRef = useRef<ReturnType<typeof setInterval> | null>(null);
    const activeRef = useRef<ChatMessage | null>(null);

    const stopTimer = useCallback(() => {
        if (timerRef.current) {
            clearInterval(timerRef.current);
            timerRef.current = null;
        }
    }, []);

    const close = useCallback(() => {
        stopTimer();
        const message = activeRef.current;
        activeRef.current = null;
        setActiveMessage(null);
        setRemaining(0);
        setLoading(false);
        if (message && hasServerId(message)) {
            const elapsedMs = Date.now() - openedAtRef.current;
            const id = message.id as number;
            if (isRealtimeConnected() && hasSessionChannel(message.session_id)) {
                whisperMediaView(message.session_id, id, false, elapsedMs);
            } else {
                void chatApi.closeMediaView(id, elapsedMs).catch(() => undefined);
            }
            const viewerId = useChatStore.getState().currentUserId;
            if (message.sender_id !== viewerId) {
                useChatStore.getState().patchMessage(message.session_id, id, { media_state: 'expired' });
            }
        }
    }, [stopTimer]);

    const startCountdown = useCallback(
        (seconds: number) => {
            setRemaining(seconds);
            stopTimer();
            timerRef.current = setInterval(() => {
                setRemaining((prev) => {
                    if (prev <= 1) {
                        setTimeout(() => close(), 0);
                        return 0;
                    }
                    return prev - 1;
                });
            }, 1000);
        },
        [close, stopTimer],
    );

    const open = useCallback(
        (message: ChatMessage) => {
            if (message.media_state === 'expired' || !hasServerId(message)) {
                return;
            }
            const duration =
                message.media_view_duration_seconds && message.media_view_duration_seconds > 0
                    ? message.media_view_duration_seconds
                    : 10;
            openedAtRef.current = Date.now();
            activeRef.current = message;
            setActiveMessage(message);
            setLoading(true);

            const id = message.id as number;
            const finishWith = (opened: ChatMessage) => {
                useChatStore.getState().mergeMessages(message.session_id, [opened]);
                activeRef.current = opened;
                setActiveMessage(opened);
                setLoading(false);
                startCountdown(duration);
            };

            if (isRealtimeConnected() && hasSessionChannel(message.session_id)) {
                whisperMediaView(message.session_id, id, true);
                // Wait briefly for ChatMessageUpdated to bring media_url; fall through to REST if needed.
                const started = Date.now();
                const poll = window.setInterval(() => {
                    const row = (useChatStore.getState().messages[message.session_id] ?? []).find((m) => m.id === id);
                    if (row?.media_url || row?.media_state === 'open') {
                        clearInterval(poll);
                        finishWith(row);
                        return;
                    }
                    if (Date.now() - started > 2500) {
                        clearInterval(poll);
                        void chatApi
                            .openMediaView(id)
                            .then(finishWith)
                            .catch(() => {
                                setLoading(false);
                                activeRef.current = null;
                                setActiveMessage(null);
                            });
                    }
                }, 120);
                return;
            }

            void chatApi
                .openMediaView(id)
                .then(finishWith)
                .catch(() => {
                    setLoading(false);
                    activeRef.current = null;
                    setActiveMessage(null);
                });
        },
        [startCountdown],
    );

    useEffect(() => () => stopTimer(), [stopTimer]);

    return { activeMessage, remaining, loading, open, close };
}
