import { describe, expect, it } from 'vitest';
import { mapToBubbleMessages } from '@/lib/chat-bubble-mapper';
import type { ChatMessage } from '@/types/api';

describe('mapToBubbleMessages', () => {
    it('marks own messages and resolves reply preview', () => {
        const messages: ChatMessage[] = [
            {
                id: 1,
                session_id: 1,
                sender_id: 2,
                content_type: 'Text',
                body: 'parent',
                media_ref: null,
                system_event: null,
                created_at: '2026-01-01T00:00:00Z',
            },
            {
                id: 2,
                session_id: 1,
                sender_id: 1,
                content_type: 'Text',
                body: 'child',
                media_ref: null,
                system_event: null,
                created_at: '2026-01-01T00:00:01Z',
                reply_to_message_id: 1,
            },
        ];

        const bubbles = mapToBubbleMessages(messages, 1);
        expect(bubbles[1]?.isOwn).toBe(true);
        expect(bubbles[1]?.reply_to?.body).toBe('parent');
        expect(bubbles[1]?.reply_to?.isFromSelf).toBe(false);
    });
});
