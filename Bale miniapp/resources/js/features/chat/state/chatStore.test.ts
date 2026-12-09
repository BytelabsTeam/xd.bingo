import { beforeEach, describe, expect, it, vi } from 'vitest';
import { resetLocallyReadSessionsForTests, useChatStore } from './chatStore';
import type { ChatMessage } from '../types';

vi.mock('../lib/cache', () => ({
    loadCachedViewerId: () => null,
    loadCachedInbox: vi.fn(() => []),
    loadCachedSession: () => null,
    loadCachedMessages: vi.fn(() => []),
    loadPartnerMeta: vi.fn(() => null),
    savePartnerMeta: vi.fn(),
    saveCachedViewerId: vi.fn(),
    saveCachedInbox: vi.fn(),
    saveCachedSession: vi.fn(),
    saveCachedMessages: vi.fn(),
}));

describe('mergeMediaUrls', () => {
    beforeEach(() => {
        resetLocallyReadSessionsForTests();
        useChatStore.setState({
            messages: {},
            sessions: {},
            inbox: [],
            inboxLoaded: false,
            currentUserId: null,
            connection: 'disconnected',
            hasEverConnected: false,
            realtimeStartFailed: false,
        });
    });

    const baseMessage = (): ChatMessage => ({
        id: 1,
        session_id: 9,
        sender_id: 2,
        content_type: 'Media',
        media_kind: 'Image',
        media_ref: 'ref-1',
        created_at: '2026-07-01T00:00:00Z',
    });

    it('hydrates missing thumbnail_url and media_url', () => {
        useChatStore.getState().setMessages(9, [baseMessage()]);

        useChatStore.getState().mergeMediaUrls(9, {
            'ref-1': {
                thumbnail_url: 'https://cdn.test/thumb.webp',
                media_url: 'https://cdn.test/full.jpg',
            },
        });

        const message = useChatStore.getState().messages[9]?.[0];
        expect(message?.thumbnail_url).toBe('https://cdn.test/thumb.webp');
        expect(message?.media_url).toBe('https://cdn.test/full.jpg');
    });

    it('does not overwrite existing urls', () => {
        useChatStore.getState().setMessages(9, [
            { ...baseMessage(), thumbnail_url: 'https://existing/thumb.webp' },
        ]);

        useChatStore.getState().mergeMediaUrls(9, {
            'ref-1': { thumbnail_url: 'https://new/thumb.webp' },
        });

        expect(useChatStore.getState().messages[9]?.[0]?.thumbnail_url).toBe('https://existing/thumb.webp');
    });

    it('ignores unknown refs and empty maps', () => {
        useChatStore.getState().setMessages(9, [baseMessage()]);

        useChatStore.getState().mergeMediaUrls(9, {});
        useChatStore.getState().mergeMediaUrls(9, { 'other-ref': { thumbnail_url: 'x' } });

        expect(useChatStore.getState().messages[9]?.[0]?.thumbnail_url).toBeUndefined();
    });

    it('is a no-op for missing session bucket', () => {
        expect(() => {
            useChatStore.getState().mergeMediaUrls(404, {
                'ref-1': { thumbnail_url: 'https://cdn.test/thumb.webp' },
            });
        }).not.toThrow();
    });
});

describe('setSession block status', () => {
    beforeEach(() => {
        useChatStore.setState({ sessions: {}, inbox: [] });
    });

    it('keeps a known block when the server payload omits block_status', () => {
        useChatStore.getState().setSession({
            id: 7,
            partner: { id: 42, display_name: 'Someone' },
            block_status: { is_blocked_by_me: true, is_blocked_by_them: false },
        });

        useChatStore.getState().setSession({ id: 7, status: 'Active', partner: { id: 42 } });

        expect(useChatStore.getState().sessions[7]?.block_status?.is_blocked_by_me).toBe(true);
    });

    it('applies an explicit unblock', () => {
        useChatStore.getState().setSession({
            id: 7,
            partner: { id: 42 },
            block_status: { is_blocked_by_me: true },
        });

        useChatStore.getState().setSession({
            id: 7,
            partner: { id: 42 },
            block_status: { is_blocked_by_me: false, is_blocked_by_them: false },
        });

        expect(useChatStore.getState().sessions[7]?.block_status?.is_blocked_by_me).toBe(false);
    });
});

describe('clearInboxUnread', () => {
    beforeEach(() => {
        resetLocallyReadSessionsForTests();
        useChatStore.setState({
            inbox: [{ session_id: 3, unread_count: 2 }],
            messages: {},
            sessions: {},
            inboxLoaded: true,
            currentUserId: 1,
            connection: 'disconnected',
            hasEverConnected: false,
            realtimeStartFailed: false,
        });
    });

    it('clears unread badge immediately', () => {
        useChatStore.getState().clearInboxUnread(3);
        expect(useChatStore.getState().inbox[0]?.unread_count).toBe(0);
    });

    it('guards against stale server inbox refresh', () => {
        useChatStore.getState().clearInboxUnread(3);
        useChatStore.getState().setInbox([{ session_id: 3, unread_count: 2 }]);
        expect(useChatStore.getState().inbox[0]?.unread_count).toBe(0);
    });

    it('allows badge to return after releaseLocallyReadSession and server update', () => {
        useChatStore.getState().clearInboxUnread(3);
        useChatStore.getState().releaseLocallyReadSession(3);
        useChatStore.getState().setInbox([{ session_id: 3, unread_count: 1 }]);
        expect(useChatStore.getState().inbox[0]?.unread_count).toBe(1);
    });
});

describe('hydrateInbox', () => {
    beforeEach(() => {
        resetLocallyReadSessionsForTests();
        useChatStore.setState({
            inbox: [],
            inboxLoaded: false,
            inboxFetching: false,
            messages: {},
            sessions: {},
            currentUserId: null,
            connection: 'disconnected',
            hasEverConnected: false,
            realtimeStartFailed: false,
        });
    });

    it('marks inbox loaded when local cache has rows', async () => {
        const { loadCachedInbox } = await import('../lib/cache');
        vi.mocked(loadCachedInbox).mockReturnValueOnce([
            { session_id: 7, unread_count: 0 },
        ]);

        useChatStore.getState().hydrateInbox();

        expect(useChatStore.getState().inboxLoaded).toBe(true);
        expect(useChatStore.getState().inbox).toHaveLength(1);
    });
});

describe('applyMessageEdited inbox preview', () => {
    const textMessage = (id: number, body: string): ChatMessage => ({
        id,
        session_id: 9,
        sender_id: 1,
        content_type: 'Text',
        body,
        created_at: '2026-07-01T00:00:00Z',
    });

    beforeEach(() => {
        resetLocallyReadSessionsForTests();
        useChatStore.setState({
            inbox: [
                {
                    session_id: 9,
                    unread_count: 0,
                    last_message_preview: 'old text',
                },
            ],
            messages: {
                9: [textMessage(10, 'old text'), textMessage(11, 'newer')],
            },
            sessions: {},
            inboxLoaded: true,
            currentUserId: 1,
            connection: 'disconnected',
            hasEverConnected: false,
            realtimeStartFailed: false,
        });
    });

    it('updates preview when last_message_id is missing but thread last id matches', () => {
        useChatStore.getState().applyMessageEdited(9, {
            message_id: 11,
            body: 'edited newer',
            edited_at: '2026-07-01T01:00:00Z',
        });

        const row = useChatStore.getState().inbox.find((r) => r.session_id === 9);
        expect(row?.last_message_preview).toBe('edited newer');
        expect(row?.last_message_id).toBe(11);
        expect(useChatStore.getState().messages[9]?.find((m) => m.id === 11)?.body).toBe('edited newer');
    });

    it('updates preview when last_message_id strictly matches', () => {
        useChatStore.setState({
            inbox: [
                {
                    session_id: 9,
                    unread_count: 0,
                    last_message_id: 11,
                    last_message_preview: 'old text',
                },
            ],
        });

        useChatStore.getState().applyMessageEdited(9, {
            message_id: 11,
            body: 'strict match edit',
            edited_at: '2026-07-01T01:00:00Z',
        });

        expect(useChatStore.getState().inbox[0]?.last_message_preview).toBe('strict match edit');
    });

    it('does not change preview when a non-last message is edited', () => {
        useChatStore.setState({
            inbox: [
                {
                    session_id: 9,
                    unread_count: 0,
                    last_message_id: 11,
                    last_message_preview: 'newer',
                },
            ],
        });

        useChatStore.getState().applyMessageEdited(9, {
            message_id: 10,
            body: 'edited older',
            edited_at: '2026-07-01T01:00:00Z',
        });

        expect(useChatStore.getState().inbox[0]?.last_message_preview).toBe('newer');
        expect(useChatStore.getState().messages[9]?.find((m) => m.id === 10)?.body).toBe('edited older');
    });

    it('still patches inbox when thread list has no matching row', () => {
        useChatStore.setState({
            inbox: [
                {
                    session_id: 9,
                    unread_count: 0,
                    last_message_id: 11,
                    last_message_preview: 'stale preview',
                },
            ],
            messages: { 9: [] },
        });

        useChatStore.getState().applyMessageEdited(9, {
            message_id: 11,
            body: 'from redis sync',
            edited_at: '2026-07-01T01:00:00Z',
        });

        expect(useChatStore.getState().inbox[0]?.last_message_preview).toBe('from redis sync');
        expect(useChatStore.getState().messages[9]).toEqual([]);
    });
});

describe('upsertInboxItem partner merge', () => {
    beforeEach(() => {
        resetLocallyReadSessionsForTests();
        useChatStore.setState({
            inbox: [
                {
                    session_id: 5,
                    unread_count: 0,
                    last_message_preview: 'hi',
                    partner: {
                        id: 42,
                        display_name: 'Sam',
                        avatar_url: 'https://cdn.test/sam.jpg',
                        gender: 'Female',
                        visibility: 'Revealed',
                    },
                },
            ],
            messages: {},
            sessions: {},
            inboxLoaded: true,
            currentUserId: 1,
            connection: 'disconnected',
            hasEverConnected: false,
            realtimeStartFailed: false,
        });
    });

    it('preserves avatar_url and gender when incoming partner omits them', () => {
        useChatStore.getState().upsertInboxItem({
            session_id: 5,
            unread_count: 1,
            last_message_preview: 'new msg',
            partner: {
                id: 42,
                display_name: 'Sam',
                visibility: 'Revealed',
            },
        });

        const partner = useChatStore.getState().inbox[0]?.partner;
        expect(partner?.avatar_url).toBe('https://cdn.test/sam.jpg');
        expect(partner?.gender).toBe('Female');
        expect(useChatStore.getState().inbox[0]?.last_message_preview).toBe('new msg');
    });

    it('accepts newer avatar_url from the incoming partner', () => {
        useChatStore.getState().upsertInboxItem({
            session_id: 5,
            unread_count: 0,
            partner: {
                id: 42,
                display_name: 'Sam',
                avatar_url: 'https://cdn.test/sam-new.jpg',
                gender: 'Female',
                visibility: 'Revealed',
            },
        });

        expect(useChatStore.getState().inbox[0]?.partner?.avatar_url).toBe('https://cdn.test/sam-new.jpg');
    });
});

describe('setInbox partner merge', () => {
    beforeEach(() => {
        resetLocallyReadSessionsForTests();
        useChatStore.setState({
            inbox: [
                {
                    session_id: 5,
                    unread_count: 0,
                    partner: {
                        id: 42,
                        display_name: 'Sam',
                        avatar_url: 'https://cdn.test/sam.jpg',
                        gender: 'Female',
                        visibility: 'Revealed',
                    },
                },
                {
                    session_id: 6,
                    unread_count: 0,
                    partner: {
                        id: 43,
                        display_name: 'Alex',
                        avatar_url: 'https://cdn.test/alex.jpg',
                        gender: 'Male',
                        visibility: 'Revealed',
                    },
                },
            ],
            messages: {},
            sessions: {},
            inboxLoaded: true,
            currentUserId: 1,
            connection: 'disconnected',
            hasEverConnected: false,
            realtimeStartFailed: false,
        });
    });

    it('does not wipe enriched avatars when a full inbox refresh omits them', () => {
        useChatStore.getState().setInbox([
            {
                session_id: 6,
                unread_count: 1,
                last_message_preview: 'ping',
                partner: {
                    id: 43,
                    display_name: 'Alex',
                    visibility: 'Revealed',
                    avatar_url: null,
                },
            },
            {
                session_id: 5,
                unread_count: 0,
                last_message_preview: 'pong',
                partner: {
                    id: 42,
                    display_name: 'Sam',
                    visibility: 'Revealed',
                    avatar_url: null,
                },
            },
        ]);

        const byId = Object.fromEntries(
            useChatStore.getState().inbox.map((row) => [row.session_id, row.partner]),
        );
        expect(byId[5]?.avatar_url).toBe('https://cdn.test/sam.jpg');
        expect(byId[5]?.gender).toBe('Female');
        expect(byId[6]?.avatar_url).toBe('https://cdn.test/alex.jpg');
        expect(byId[6]?.gender).toBe('Male');
    });
});

describe('trimMessagesToEntryWindow', () => {
    const textMessage = (id: number): ChatMessage => ({
        id,
        session_id: 9,
        sender_id: 1,
        content_type: 'Text',
        body: `m${id}`,
        created_at: `2026-07-01T00:00:${String(id).padStart(2, '0')}Z`,
    });

    beforeEach(() => {
        resetLocallyReadSessionsForTests();
        useChatStore.setState({
            messages: {},
            sessions: {},
            inbox: [],
            inboxLoaded: false,
            currentUserId: 1,
            connection: 'disconnected',
            hasEverConnected: false,
            realtimeStartFailed: false,
        });
    });

    it('trims in-memory history to the entry window and keeps ephemerals', () => {
        const history = Array.from({ length: 40 }, (_, i) => textMessage(i + 1));
        const pending: ChatMessage = {
            id: null,
            session_id: 9,
            sender_id: 1,
            content_type: 'Text',
            body: 'sending',
            created_at: '2026-07-01T00:01:00Z',
            client_message_id: 'cid-open',
            _local: true,
            _sendState: 'pending',
        };
        useChatStore.setState({ messages: { 9: [...history, pending] } });

        const trimmed = useChatStore.getState().trimMessagesToEntryWindow(9, 20);

        expect(trimmed.filter((m) => m.id != null && m.id > 0)).toHaveLength(20);
        expect(trimmed[0]?.id).toBe(21);
        expect(trimmed.some((m) => m.client_message_id === 'cid-open')).toBe(true);
        expect(useChatStore.getState().messages[9]).toHaveLength(21);
    });

    it('hydrateMessages loads only the entry window from cache', async () => {
        const { loadCachedMessages } = await import('../lib/cache');
        vi.mocked(loadCachedMessages).mockReturnValueOnce(
            Array.from({ length: 80 }, (_, i) => textMessage(i + 1)),
        );

        const hydrated = useChatStore.getState().hydrateMessages(9);

        expect(hydrated).toHaveLength(20);
        expect(hydrated[0]?.id).toBe(61);
        expect(hydrated[19]?.id).toBe(80);
        expect(useChatStore.getState().messages[9]).toHaveLength(20);
    });
});
