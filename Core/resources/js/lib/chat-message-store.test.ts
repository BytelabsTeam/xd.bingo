import 'fake-indexeddb/auto';
import { beforeEach, describe, expect, it } from 'vitest';
import { mergeMessagesById } from '@/lib/chat-message-reply';
import {
    getDeletedSinceMs,
    hydrateSessionMessages,
    loadInboxSnapshot,
    removeDeletedMessages,
    resetChatMessageStore,
    saveInboxSnapshot,
    setDeletedSinceMs,
    syncEntryWindow,
    syncSessionMessages,
    upsertInboxSnapshotItem,
} from '@/lib/chat-message-store';
import {
    matchesDeletedMessage,
    stripReplyToDeletedParent,
} from '@/lib/realtime-events';
import { resolveChatConnectionSubtitle } from '@/lib/chat-connection-status';
import type { ChatInboxItem, ChatMessage } from '@/types/api';
import { vi } from 'vitest';

const SESSION_ID = 42;

function msg(partial: Partial<ChatMessage> & Pick<ChatMessage, 'id'>): ChatMessage {
    return {
        session_id: SESSION_ID,
        sender_id: 1,
        content_type: 'Text',
        body: 'hello',
        media_ref: null,
        system_event: null,
        created_at: '2026-01-01T00:00:00Z',
        ...partial,
    };
}

describe('syncEntryWindow', () => {
    beforeEach(async () => {
        await resetChatMessageStore();
    });

    it('preserves unpersisted local rows not present in the server window', async () => {
        await syncSessionMessages(SESSION_ID, [
            msg({
                id: -1,
                client_message_id: 'pending-local',
                body: 'still sending',
                send_status: 'pending',
            }),
        ]);

        await syncEntryWindow(SESSION_ID, [
            msg({ id: 100, body: 'server message' }),
        ]);

        const cached = await hydrateSessionMessages(SESSION_ID);
        expect(cached.some((row) => row.client_message_id === 'pending-local' && row.id === -1)).toBe(
            true,
        );
        expect(cached.some((row) => row.id === 100)).toBe(true);
    });

    it('rebinds unpersisted rows when the server window includes their numeric id', async () => {
        await syncSessionMessages(SESSION_ID, [
            msg({
                id: -1,
                client_message_id: 'abc-123',
                body: 'optimistic',
                send_status: 'sent',
            }),
        ]);

        await syncEntryWindow(SESSION_ID, [
            msg({
                id: 55,
                client_message_id: 'abc-123',
                body: 'persisted',
            }),
        ]);

        const cached = await hydrateSessionMessages(SESSION_ID);
        expect(cached.some((row) => row.id === -1)).toBe(false);
        expect(cached.find((row) => row.client_message_id === 'abc-123')?.id).toBe(55);
    });

    it('leaves orphan unpersisted rows without numeric ids across syncs', async () => {
        await syncSessionMessages(SESSION_ID, [
            msg({
                id: -1,
                client_message_id: 'orphan',
                body: 'local only',
            }),
        ]);

        await syncEntryWindow(SESSION_ID, [msg({ id: 200, body: 'latest' })]);
        await syncEntryWindow(SESSION_ID, [msg({ id: 201, body: 'newer' })]);

        const cached = await hydrateSessionMessages(SESSION_ID);
        expect(cached.some((row) => row.client_message_id === 'orphan')).toBe(true);
    });
});

describe('removeDeletedMessages', () => {
    beforeEach(async () => {
        await resetChatMessageStore();
    });

    it('purges by id and client_message_id and clears reply quotes', async () => {
        await syncSessionMessages(SESSION_ID, [
            msg({ id: 10, body: 'parent', client_message_id: 'parent-c' }),
            msg({
                id: 11,
                body: 'child',
                reply_to_message_id: 10,
                reply_to: {
                    id: 10,
                    sender_id: 1,
                    body: 'parent',
                    content_type: 'Text',
                },
            }),
            msg({ id: -2, body: 'ephemeral', client_message_id: 'gone-c' }),
        ]);

        await removeDeletedMessages(SESSION_ID, [
            { message_id: 10, client_message_id: 'parent-c' },
            { message_id: null, client_message_id: 'gone-c' },
        ]);

        const cached = await hydrateSessionMessages(SESSION_ID);
        expect(cached.some((row) => row.id === 10)).toBe(false);
        expect(cached.some((row) => row.client_message_id === 'gone-c')).toBe(false);
        const child = cached.find((row) => row.id === 11);
        expect(child?.reply_to).toBeNull();
        expect(child?.reply_to_message_id).toBeNull();
    });

    it('persists deletedSince cursor', async () => {
        expect(await getDeletedSinceMs(SESSION_ID)).toBe(0);
        await setDeletedSinceMs(SESSION_ID, 1_700_000_000_000);
        expect(await getDeletedSinceMs(SESSION_ID)).toBe(1_700_000_000_000);
    });
});

describe('deleted message helpers', () => {
    it('matches by id or client_message_id', () => {
        const row = msg({ id: 5, client_message_id: 'c-1' });
        expect(matchesDeletedMessage(row, { message_id: 5 })).toBe(true);
        expect(matchesDeletedMessage(row, { client_message_id: 'c-1' })).toBe(true);
        expect(matchesDeletedMessage(row, { message_id: 9 })).toBe(false);
    });

    it('strips reply_to when parent is deleted', () => {
        const rows = [
            msg({
                id: 2,
                reply_to_message_id: 1,
                reply_to: { id: 1, sender_id: 1, body: 'x', content_type: 'Text' },
            }),
        ];
        const next = stripReplyToDeletedParent(rows, { message_id: 1 });
        expect(next[0]?.reply_to).toBeNull();
        expect(next[0]?.reply_to_message_id).toBeNull();
    });
});

describe('updating status is independent of deleted sync', () => {
    it('clears updating when isSyncing is false even if deletes are pending work', () => {
        const t = vi.fn((key: string) => key);
        expect(
            resolveChatConnectionSubtitle({
                connectionState: 'connected',
                isSyncing: false,
                t,
            }),
        ).toBe('');
    });
});

describe('entry window merge', () => {
    it('keeps pending locals while merging the last server window', () => {
        const cached = [
            msg({
                id: -3,
                client_message_id: 'pending-two',
                body: 'queued',
                send_status: 'pending',
            }),
        ];
        const incoming = [
            msg({ id: 10, body: 'one' }),
            msg({ id: 11, body: 'two' }),
        ];

        const merged = mergeMessagesById(cached, incoming.reverse());
        expect(merged).toHaveLength(3);
        expect(merged.some((row) => row.client_message_id === 'pending-two')).toBe(true);
        expect(merged.some((row) => row.id === 11)).toBe(true);
    });
});

describe('inbox snapshot cache', () => {
    beforeEach(async () => {
        await resetChatMessageStore();
    });

    const item = (sessionId: number): ChatInboxItem => ({
        session_id: sessionId,
        product_line: 'RandomMatch',
        last_message_at: '2026-07-01T12:00:00Z',
        last_message_id: 1,
        last_message_preview: 'hi',
        unread_count: 0,
        last_message_is_mine: false,
        last_message_read_state: null,
        last_message_reactions_summary: [],
        partner: {
            id: 2,
            display_name: 'Partner',
            visibility: 'Anonymous',
            presence: null,
        },
        is_active: true,
        is_pinned: false,
        pinned_at: null,
        is_muted: false,
        muted_at: null,
    });

    it('persists and reloads full inbox rows', async () => {
        await saveInboxSnapshot([item(1), item(2)]);
        const loaded = await loadInboxSnapshot();
        expect(loaded).toHaveLength(2);
        expect(loaded[0]?.session_id).toBe(1);
    });

    it('upserts a single inbox row into the snapshot', async () => {
        await saveInboxSnapshot([item(1)]);
        await upsertInboxSnapshotItem({ ...item(1), unread_count: 3 });
        const loaded = await loadInboxSnapshot();
        expect(loaded[0]?.unread_count).toBe(3);
    });
});
