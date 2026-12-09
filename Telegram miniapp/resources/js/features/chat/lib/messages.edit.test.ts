import { describe, expect, it } from 'vitest';
import {
    applyMessageEditedToList,
    mergeMessagesById,
    resolveMergedBody,
} from './messages';
import type { ChatMessage } from '../types';

function msg(partial: Partial<ChatMessage> & Pick<ChatMessage, 'id' | 'sender_id'>): ChatMessage {
    return {
        session_id: 7,
        content_type: 'Text',
        body: 'x',
        created_at: '2026-07-18T00:00:00Z',
        ...partial,
    };
}

describe('resolveMergedBody', () => {
    it('keeps edited base body when incoming has no edit markers', () => {
        expect(
            resolveMergedBody(
                {
                    body: 'new text',
                    is_edited: true,
                    edited_at: '2026-07-25T12:00:00Z',
                },
                { body: 'old text' },
            ),
        ).toBe('new text');
    });

    it('prefers incoming body when its edited_at is newer', () => {
        expect(
            resolveMergedBody(
                {
                    body: 'first edit',
                    is_edited: true,
                    edited_at: '2026-07-25T11:00:00Z',
                },
                {
                    body: 'second edit',
                    is_edited: true,
                    edited_at: '2026-07-25T12:00:00Z',
                },
            ),
        ).toBe('second edit');
    });

    it('keeps base body when base edited_at is newer', () => {
        expect(
            resolveMergedBody(
                {
                    body: 'newer local',
                    is_edited: true,
                    edited_at: '2026-07-25T13:00:00Z',
                },
                {
                    body: 'stale',
                    is_edited: true,
                    edited_at: '2026-07-25T12:00:00Z',
                },
            ),
        ).toBe('newer local');
    });
});

describe('mergeMessagesById edit freshness', () => {
    it('does not let unedited stale list overwrite edited body', () => {
        const existing = [
            msg({
                id: 42,
                sender_id: 1,
                body: 'edited',
                is_edited: true,
                edited_at: '2026-07-25T12:00:00Z',
            }),
        ];
        const incoming = [msg({ id: 42, sender_id: 1, body: 'original' })];
        const merged = mergeMessagesById(existing, incoming);
        expect(merged[0]?.body).toBe('edited');
        expect(merged[0]?.is_edited).toBe(true);
        expect(merged[0]?.edited_at).toBe('2026-07-25T12:00:00Z');
    });

    it('takes incoming body when incoming edited_at is newer', () => {
        const existing = [
            msg({
                id: 42,
                sender_id: 1,
                body: 'first',
                is_edited: true,
                edited_at: '2026-07-25T11:00:00Z',
            }),
        ];
        const incoming = [
            msg({
                id: 42,
                sender_id: 1,
                body: 'second',
                is_edited: true,
                edited_at: '2026-07-25T12:00:00Z',
            }),
        ];
        const merged = mergeMessagesById(existing, incoming);
        expect(merged[0]?.body).toBe('second');
        expect(merged[0]?.edited_at).toBe('2026-07-25T12:00:00Z');
    });
});

describe('applyMessageEditedToList', () => {
    it('patches body and is_edited by server message_id', () => {
        const rows = [msg({ id: 42, sender_id: 1, body: 'old' })];
        const next = applyMessageEditedToList(rows, {
            message_id: 42,
            body: 'new',
            edited_at: '2026-07-25T12:00:00Z',
        });
        expect(next[0]?.body).toBe('new');
        expect(next[0]?.is_edited).toBe(true);
        expect(next[0]?.edited_at).toBe('2026-07-25T12:00:00Z');
    });

    it('refreshes reply quote body when parent is edited', () => {
        const rows = [
            msg({ id: 1, sender_id: 1, body: 'parent' }),
            msg({
                id: 2,
                sender_id: 2,
                body: 'child',
                reply_to_message_id: 1,
                reply_to: { id: 1, sender_id: 1, content_type: 'Text', body: 'parent' },
            }),
        ];
        const next = applyMessageEditedToList(rows, {
            message_id: 1,
            body: 'parent edited',
            edited_at_ms: 1721300000123,
        });
        expect(next[0]?.body).toBe('parent edited');
        expect(next[1]?.reply_to?.body).toBe('parent edited');
    });

    it('matches by client_message_id', () => {
        const cid = 'cccccccc-cccc-4ccc-8ccc-cccccccccccc';
        const rows = [msg({ id: null, sender_id: 1, client_message_id: cid, body: 'old' })];
        const next = applyMessageEditedToList(rows, {
            message_id: null,
            client_message_id: cid,
            body: 'new',
            edited_at_ms: 1,
        });
        expect(next[0]?.body).toBe('new');
        expect(next[0]?.is_edited).toBe(true);
    });
});
