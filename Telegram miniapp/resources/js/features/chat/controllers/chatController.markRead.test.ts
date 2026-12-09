import { beforeEach, describe, expect, it, vi } from 'vitest';
import { useChatStore, resetLocallyReadSessionsForTests } from '../state/chatStore';
import type { ChatMessage } from '../types';

const whisperMarkRead = vi.fn();
const isRealtimeConnected = vi.fn();
const hasSessionChannel = vi.fn();
const apiPost = vi.fn();

vi.mock('../lib/cache', () => ({
    loadCachedViewerId: () => null,
    loadCachedInbox: () => [],
    loadCachedSession: () => null,
    loadCachedMessages: () => [],
    saveCachedViewerId: vi.fn(),
    saveCachedInbox: vi.fn(),
    saveCachedSession: vi.fn(),
    saveCachedMessages: vi.fn(),
    rebindCachedMessageId: vi.fn(),
}));

vi.mock('./realtimeController', () => ({
    whisperMarkRead: (...args: unknown[]) => whisperMarkRead(...args),
    isRealtimeConnected: () => isRealtimeConnected(),
    hasSessionChannel: (sessionId: number) => hasSessionChannel(sessionId),
    whisperSendMessage: vi.fn(),
    whisperReaction: vi.fn(),
}));

vi.mock('@/platform/api/client', () => ({
    apiPost: (...args: unknown[]) => apiPost(...args),
    apiGet: vi.fn(),
    apiRequest: vi.fn(),
    ApiError: class ApiError extends Error {},
}));

vi.mock('@/platform/api/endpoints', () => ({
    CHAT_API: '/api/chat',
    CHAT_PRESENCE_API: '/api/miniapp/chat',
}));

vi.mock('@/features/stranger/state/strangerStore', () => ({
    useStrangerStore: {
        getState: () => ({ showToast: vi.fn() }),
    },
}));

import {
    markSessionReadUpTo,
    replayPendingRead,
    resetPendingReadForTests,
} from './chatController';

describe('markSessionReadUpTo', () => {
    beforeEach(() => {
        whisperMarkRead.mockReset();
        isRealtimeConnected.mockReset();
        hasSessionChannel.mockReset();
        apiPost.mockReset();
        resetLocallyReadSessionsForTests();
        resetPendingReadForTests();
        useChatStore.setState({
            inbox: [{ session_id: 7, unread_count: 3, partner: { id: 2, display_name: 'A' } }],
            messages: {},
            sessions: {},
            connection: 'connected',
        });
    });

    it('uses WS whisper when connected and session channel is ready', async () => {
        isRealtimeConnected.mockReturnValue(true);
        hasSessionChannel.mockReturnValue(true);
        whisperMarkRead.mockReturnValue(true);

        await expect(markSessionReadUpTo(7, 42)).resolves.toBe(true);

        expect(whisperMarkRead).toHaveBeenCalledWith(7, 42);
        expect(apiPost).not.toHaveBeenCalled();
    });

    it('falls back to REST when WS channel is unavailable', async () => {
        isRealtimeConnected.mockReturnValue(false);
        hasSessionChannel.mockReturnValue(false);
        apiPost.mockResolvedValue({ session_id: 7, unread_count: 0 });

        await expect(markSessionReadUpTo(7, 42)).resolves.toBe(true);

        expect(whisperMarkRead).not.toHaveBeenCalled();
        expect(apiPost).toHaveBeenCalledWith('/sessions/7/read', { last_read_message_id: 42 }, '/api/chat');
        expect(useChatStore.getState().inbox.find((row) => row.session_id === 7)?.unread_count).toBe(0);
    });

    it('queues pending read and retries via replayPendingRead after failure', async () => {
        isRealtimeConnected.mockReturnValue(false);
        hasSessionChannel.mockReturnValue(false);
        apiPost.mockRejectedValueOnce(new Error('network')).mockResolvedValueOnce({ session_id: 7, unread_count: 0 });

        await expect(markSessionReadUpTo(7, 55)).resolves.toBe(false);

        replayPendingRead(7);

        await vi.waitFor(() => {
            expect(apiPost).toHaveBeenCalledTimes(2);
        });
    });

    it('returns false for invalid message id', async () => {
        await expect(markSessionReadUpTo(7, 0)).resolves.toBe(false);
        expect(whisperMarkRead).not.toHaveBeenCalled();
        expect(apiPost).not.toHaveBeenCalled();
    });
});

describe('markSessionRead inbox UX', () => {
    beforeEach(() => {
        resetLocallyReadSessionsForTests();
        resetPendingReadForTests();
        useChatStore.setState({
            inbox: [{ session_id: 9, unread_count: 4 }],
            messages: {
                9: [
                    {
                        id: 10,
                        session_id: 9,
                        sender_id: 2,
                        content_type: 'Text',
                        created_at: '2026-07-01T00:00:00Z',
                    } satisfies ChatMessage,
                ],
            },
            sessions: {},
            connection: 'connected',
        });
    });

    it('clearInboxUnread zeroes badge immediately', () => {
        useChatStore.getState().clearInboxUnread(9);
        expect(useChatStore.getState().inbox.find((row) => row.session_id === 9)?.unread_count).toBe(0);
    });

    it('setInbox keeps unread at zero for locally read sessions when server is stale', () => {
        useChatStore.getState().clearInboxUnread(9);

        useChatStore.getState().setInbox([
            { session_id: 9, unread_count: 4, last_message_preview: 'hi' },
        ]);

        expect(useChatStore.getState().inbox.find((row) => row.session_id === 9)?.unread_count).toBe(0);
    });
});
