import { describe, expect, it } from 'vitest';
import { ENTRY_MESSAGE_WINDOW, trimToEntryWindow } from './messages';
import type { ChatMessage } from '../types';

function textMessage(id: number, body = `m${id}`): ChatMessage {
    return {
        id,
        session_id: 1,
        sender_id: 2,
        content_type: 'Text',
        body,
        created_at: `2026-07-01T00:00:${String(id).padStart(2, '0')}Z`,
    };
}

function ephemeral(clientMessageId: string, body = 'pending'): ChatMessage {
    return {
        id: null,
        session_id: 1,
        sender_id: 2,
        content_type: 'Text',
        body,
        created_at: '2026-07-01T00:01:00Z',
        client_message_id: clientMessageId,
        _local: true,
        _sendState: 'pending',
    };
}

describe('trimToEntryWindow', () => {
    it('keeps only the newest ENTRY_MESSAGE_WINDOW server rows', () => {
        const messages = Array.from({ length: 50 }, (_, i) => textMessage(i + 1));
        const trimmed = trimToEntryWindow(messages, ENTRY_MESSAGE_WINDOW);

        expect(trimmed).toHaveLength(ENTRY_MESSAGE_WINDOW);
        expect(trimmed[0]?.id).toBe(31);
        expect(trimmed[trimmed.length - 1]?.id).toBe(50);
    });

    it('preserves unpersisted ephemerals after the server window', () => {
        const messages = [
            ...Array.from({ length: 25 }, (_, i) => textMessage(i + 1)),
            ephemeral('cid-1'),
        ];
        const trimmed = trimToEntryWindow(messages, 20);

        expect(trimmed.filter((m) => m.id != null && m.id > 0)).toHaveLength(20);
        expect(trimmed.some((m) => m.client_message_id === 'cid-1')).toBe(true);
        expect(trimmed[trimmed.length - 1]?.client_message_id).toBe('cid-1');
    });

    it('is a no-op when already within the window', () => {
        const messages = [textMessage(1), textMessage(2)];
        expect(trimToEntryWindow(messages, 20)).toEqual(messages);
    });
});
