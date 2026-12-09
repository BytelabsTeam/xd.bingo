import { describe, expect, it } from 'vitest';
import { matchesDeletedMessage, stripReplyToDeletedParent } from './messages';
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

describe('matchesDeletedMessage', () => {
    it('matches by server message_id', () => {
        expect(matchesDeletedMessage(msg({ id: 42, sender_id: 1 }), { message_id: 42 })).toBe(true);
        expect(matchesDeletedMessage(msg({ id: 41, sender_id: 1 }), { message_id: 42 })).toBe(false);
    });

    it('matches by client_message_id', () => {
        const row = msg({
            id: null,
            sender_id: 1,
            client_message_id: 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
        });
        expect(
            matchesDeletedMessage(row, {
                message_id: null,
                client_message_id: 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
            }),
        ).toBe(true);
    });
});

describe('stripReplyToDeletedParent', () => {
    it('clears reply quote when parent server id was deleted', () => {
        const rows = [
            msg({
                id: 2,
                sender_id: 2,
                reply_to_message_id: 1,
                reply_to: { id: 1, sender_id: 1, content_type: 'Text', body: 'parent' },
            }),
        ];
        const next = stripReplyToDeletedParent(rows, { message_id: 1 });
        expect(next[0]?.reply_to).toBeNull();
        expect(next[0]?.reply_to_message_id).toBeNull();
        expect(next[0]?.reply_to_client_message_id).toBeNull();
    });

    it('clears reply quote when parent client_message_id was deleted', () => {
        const cid = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
        const rows = [
            msg({
                id: 3,
                sender_id: 2,
                reply_to_client_message_id: cid,
                reply_to: { id: 0, sender_id: 1, content_type: 'Text', body: 'parent' },
            }),
        ];
        const next = stripReplyToDeletedParent(rows, { client_message_id: cid });
        expect(next[0]?.reply_to).toBeNull();
        expect(next[0]?.reply_to_client_message_id).toBeNull();
    });
});
