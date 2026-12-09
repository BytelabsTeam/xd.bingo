import { describe, expect, it } from 'vitest';
import type { ChatMessage } from '../types';
import { findFirstUnreadMessageId } from './unread';

function msg(id: number, senderId: number, contentType: ChatMessage['content_type'] = 'Text'): ChatMessage {
    return {
        id,
        session_id: 1,
        sender_id: senderId,
        content_type: contentType,
        created_at: `2026-01-01T00:00:0${id}Z`,
    };
}

describe('findFirstUnreadMessageId', () => {
    const me = 10;
    const partner = 20;

    it('returns null when unreadCount is zero', () => {
        expect(findFirstUnreadMessageId([msg(1, partner)], 0, me)).toBeNull();
    });

    it('returns null when there are no partner messages', () => {
        expect(findFirstUnreadMessageId([msg(1, me), msg(2, me)], 2, me)).toBeNull();
    });

    it('finds the oldest message in the unread tail', () => {
        const messages = [
            msg(1, partner),
            msg(2, me),
            msg(3, partner),
            msg(4, partner),
            msg(5, partner),
        ];
        expect(findFirstUnreadMessageId(messages, 2, me)).toBe(4);
    });

    it('skips system messages when counting unread', () => {
        const messages = [
            msg(1, partner),
            msg(2, partner, 'System'),
            msg(3, partner),
        ];
        expect(findFirstUnreadMessageId(messages, 2, me)).toBe(1);
    });

    it('caps at available partner messages when unreadCount exceeds loaded history', () => {
        const messages = [msg(1, partner), msg(2, partner)];
        expect(findFirstUnreadMessageId(messages, 5, me)).toBe(1);
    });
});
