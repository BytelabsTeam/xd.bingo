import { describe, expect, it } from 'vitest';
import { canEditChatMessage, CHAT_EDIT_WINDOW_MS, isWithinChatEditWindow } from './chatEdit';

describe('isWithinChatEditWindow', () => {
    it('allows messages without created_at', () => {
        expect(isWithinChatEditWindow(null)).toBe(true);
        expect(isWithinChatEditWindow(undefined)).toBe(true);
    });

    it('allows within 48h and rejects after', () => {
        const now = Date.parse('2026-07-25T12:00:00Z');
        const fresh = new Date(now - 60_000).toISOString();
        const stale = new Date(now - CHAT_EDIT_WINDOW_MS - 1).toISOString();
        expect(isWithinChatEditWindow(fresh, now)).toBe(true);
        expect(isWithinChatEditWindow(stale, now)).toBe(false);
    });
});

describe('canEditChatMessage', () => {
    const now = Date.parse('2026-07-25T12:00:00Z');
    const created = new Date(now - 3_600_000).toISOString();

    it('requires own Text or Media within window', () => {
        expect(
            canEditChatMessage(
                { sender_id: 1, content_type: 'Text', created_at: created },
                1,
                now,
            ),
        ).toBe(true);
        expect(
            canEditChatMessage(
                { sender_id: 1, content_type: 'Media', created_at: created },
                1,
                now,
            ),
        ).toBe(true);
        expect(
            canEditChatMessage(
                { sender_id: 2, content_type: 'Text', created_at: created },
                1,
                now,
            ),
        ).toBe(false);
        expect(
            canEditChatMessage(
                { sender_id: 1, content_type: 'System', created_at: created },
                1,
                now,
            ),
        ).toBe(false);
    });

    it('rejects failed local rows', () => {
        expect(
            canEditChatMessage(
                {
                    sender_id: 1,
                    content_type: 'Text',
                    created_at: created,
                    _local: true,
                    _sendState: 'failed',
                },
                1,
                now,
            ),
        ).toBe(false);
    });
});
