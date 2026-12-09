import { useEffect } from 'react';
import { ApiError, clearAuthToken, ensureAuthenticated } from '@/platform/api/client';
import { chatApi } from '../api';

const HEARTBEAT_MS = 20_000;

function logPresenceError(action: string, error: unknown): void {
    if (window.__MINIAPP_CONFIG__?.appDebug) {
        console.warn(`[chat-presence] ${action} failed`, error);
    }
}

async function withPresenceReauth<T>(
    action: string,
    request: () => Promise<T>,
    retried = false,
): Promise<T | undefined> {
    try {
        return await request();
    } catch (error) {
        if (!retried && error instanceof ApiError && error.status === 401) {
            clearAuthToken();
            await ensureAuthenticated();
            return withPresenceReauth(action, request, true);
        }
        logPresenceError(action, error);
        return undefined;
    }
}

/**
 * Heartbeat the backend while a chat thread is open so bot push notifications
 * for that session are suppressed (the user already sees messages live).
 */
export function useChatPresence(sessionId: number, enabled: boolean): void {
    useEffect(() => {
        if (!enabled || sessionId <= 0) {
            return;
        }

        const touch = () => {
            void withPresenceReauth('setPresence', () => chatApi.setPresence(sessionId));
        };

        const clear = () => {
            void withPresenceReauth('clearPresence', () => chatApi.clearPresence());
        };

        touch();
        const interval = setInterval(touch, HEARTBEAT_MS);

        const onVisibility = () => {
            if (document.visibilityState === 'hidden') {
                clear();
            } else {
                touch();
            }
        };

        document.addEventListener('visibilitychange', onVisibility);

        return () => {
            clearInterval(interval);
            document.removeEventListener('visibilitychange', onVisibility);
            clear();
        };
    }, [sessionId, enabled]);
}
