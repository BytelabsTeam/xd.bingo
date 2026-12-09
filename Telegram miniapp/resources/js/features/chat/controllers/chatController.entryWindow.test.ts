import { beforeEach, describe, expect, it, vi } from 'vitest';
import { useChatStore, resetLocallyReadSessionsForTests } from '../state/chatStore';
import type { ChatMessage } from '../types';

const listMessagesPreferWs = vi.fn();
const getSession = vi.fn();
const isRealtimeConnected = vi.fn(() => false);
const hasSessionChannel = vi.fn(() => false);

vi.mock('../lib/cache', () => ({
    loadCachedViewerId: () => 1,
    loadCachedInbox: () => [],
    loadCachedSession: () => null,
    loadCachedMessages: () => [],
    loadDeletedSinceMs: () => 0,
    loadEditedSinceMs: () => 0,
    loadPartnerMeta: () => null,
    saveDeletedSinceMs: vi.fn(),
    saveEditedSinceMs: vi.fn(),
    savePartnerMeta: vi.fn(),
    saveCachedViewerId: vi.fn(),
    saveCachedInbox: vi.fn(),
    saveCachedSession: vi.fn(),
    saveCachedMessages: vi.fn(),
    rebindCachedMessageId: vi.fn(),
}));

vi.mock('./realtimeController', () => ({
    ensureRealtime: vi.fn(),
    hasSessionChannel: (...args: unknown[]) => hasSessionChannel(...args),
    isRealtimeConnected: () => isRealtimeConnected(),
    subscribeSession: vi.fn(),
    whisperMarkRead: vi.fn(),
    whisperReaction: vi.fn(),
    whisperSendMessage: vi.fn(),
}));

vi.mock('../api', () => ({
    chatApi: {
        listMessagesPreferWs: (...args: unknown[]) => listMessagesPreferWs(...args),
        getSession: (...args: unknown[]) => getSession(...args),
        fetchDeletedMessagesPreferWs: vi.fn(),
        fetchEditedMessagesPreferWs: vi.fn(),
    },
}));

vi.mock('@/features/stranger/api/aiMatchApi', () => ({
    refreshAiMatchListCache: vi.fn(),
}));

vi.mock('@/features/stranger/state/strangerStore', () => ({
    useStrangerStore: {
        getState: () => ({ showToast: vi.fn() }),
    },
}));

vi.mock('@/platform/lib/viewerId', () => ({
    getTelegramViewerId: () => 1,
}));

import { openSession, resetOlderPagingForTests } from './chatController';

function textMessage(id: number): ChatMessage {
    return {
        id,
        session_id: 9,
        sender_id: 1,
        content_type: 'Text',
        body: `m${id}`,
        created_at: `2026-07-01T00:00:${String(id).padStart(2, '0')}Z`,
    };
}

describe('openSession entry window', () => {
    beforeEach(() => {
        resetLocallyReadSessionsForTests();
        resetOlderPagingForTests();
        listMessagesPreferWs.mockReset();
        getSession.mockReset();
        getSession.mockResolvedValue({ id: 9, partner: { id: 2, display_name: 'A' } });
        listMessagesPreferWs.mockResolvedValue({
            data: Array.from({ length: 20 }, (_, i) => textMessage(i + 81)),
        });
        useChatStore.setState({
            currentUserId: 1,
            inbox: [],
            messages: {
                9: Array.from({ length: 100 }, (_, i) => textMessage(i + 1)),
            },
            sessions: { 9: { id: 9, partner: { id: 2, display_name: 'A' } } },
            connection: 'disconnected',
            hasEverConnected: false,
            realtimeStartFailed: false,
            entrySyncing: {},
        });
    });

    it('trims prior scroll-up history before entry sync', async () => {
        await openSession(9);

        const rows = useChatStore.getState().messages[9] ?? [];
        // Memory was 100; after trim + merge of page-1 (ids 81–100) stay within entry window.
        expect(rows.every((m) => m.id == null || m.id >= 81)).toBe(true);
        expect(rows.length).toBeLessThanOrEqual(20);
        expect(listMessagesPreferWs).toHaveBeenCalledWith(
            9,
            { page: 1, perPage: 20 },
            false,
        );
    });
});
