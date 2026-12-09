import { describe, expect, it } from 'vitest';
import { mergeMessagesById } from '@/lib/chat-message-reply';
import type { ChatMessage } from '@/types/api';

function msg(partial: Partial<ChatMessage> & Pick<ChatMessage, 'id'>): ChatMessage {
    return {
        session_id: 1,
        sender_id: 1,
        content_type: 'Text',
        body: 'hello',
        media_ref: null,
        system_event: null,
        created_at: '2026-01-01T00:00:00Z',
        ...partial,
    };
}

describe('mergeMessagesById', () => {
    it('deduplicates by server id', () => {
        const existing = [msg({ id: 1, body: 'old' })];
        const incoming = [msg({ id: 1, body: 'new' })];
        const merged = mergeMessagesById(existing, incoming);
        expect(merged).toHaveLength(1);
        expect(merged[0]?.body).toBe('new');
    });

    it('preserves local body when incoming persist stub has null body', () => {
        const existing = [
            msg({
                id: -1,
                client_message_id: 'abc',
                body: 'hello from ephemeral',
                send_status: 'pending',
            }),
        ];
        const incoming = [
            msg({
                id: 10,
                client_message_id: 'abc',
                body: null,
            }),
        ];
        const merged = mergeMessagesById(existing, incoming);
        expect(merged).toHaveLength(1);
        expect(merged[0]?.id).toBe(10);
        expect(merged[0]?.body).toBe('hello from ephemeral');
    });

    it('drops local row when incoming matches client_message_id', () => {
        const existing = [
            msg({
                id: -1,
                client_message_id: 'abc',
                send_status: 'pending',
            }),
        ];
        const incoming = [
            msg({
                id: 10,
                client_message_id: 'abc',
                send_status: 'sent',
            }),
        ];
        const merged = mergeMessagesById(existing, incoming);
        expect(merged.some((m) => m.id === -1)).toBe(false);
        expect(merged.some((m) => m.id === 10)).toBe(true);
    });

    it('preserves pending local rows not yet acked', () => {
        const existing = [
            msg({
                id: -2,
                client_message_id: 'pending-one',
                body: 'still sending',
                send_status: 'pending',
            }),
        ];
        const incoming = [msg({ id: 5, body: 'different message' })];
        const merged = mergeMessagesById(existing, incoming);
        expect(merged).toHaveLength(2);
    });

    it('drops optimistic row when server copy with same content already merged', () => {
        const existing = [
            msg({
                id: -1,
                sender_id: 2,
                body: 'hello',
                send_status: 'pending',
                created_at: '2026-01-01T00:00:01Z',
            }),
        ];
        const incoming = [
            msg({
                id: 10,
                sender_id: 2,
                body: 'hello',
                created_at: '2026-01-01T00:00:01Z',
            }),
        ];
        const merged = mergeMessagesById(existing, incoming);
        expect(merged).toHaveLength(1);
        expect(merged[0]?.id).toBe(10);
    });
});
