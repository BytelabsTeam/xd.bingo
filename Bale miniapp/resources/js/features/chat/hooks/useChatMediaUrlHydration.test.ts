import { beforeEach, describe, expect, it, vi } from 'vitest';
import { collectImageRefsNeedingHydration } from './useChatMediaUrlHydration';
import type { ChatMessage } from '../types';

function imageMessage(overrides: Partial<ChatMessage> = {}): ChatMessage {
    return {
        id: 1,
        session_id: 9,
        sender_id: 2,
        content_type: 'Media',
        media_kind: 'Image',
        media_ref: 'ref-1',
        created_at: '2026-07-01T00:00:00Z',
        ...overrides,
    };
}

describe('collectImageRefsNeedingHydration', () => {
    it('collects image refs missing thumbnail_url', () => {
        const messages: ChatMessage[] = [
            imageMessage({ id: 1, media_ref: 'ref-1' }),
            imageMessage({ id: 2, media_ref: 'ref-2', thumbnail_url: 'https://cdn.test/thumb.webp' }),
            imageMessage({ id: 3, media_ref: 'ref-3', media_state: 'expired' }),
        ];

        expect(collectImageRefsNeedingHydration(messages)).toEqual(['ref-1']);
    });

    it('skips non-image media and text messages', () => {
        const messages: ChatMessage[] = [
            imageMessage({ media_kind: 'Video', media_ref: 'vid-1' }),
            imageMessage({ content_type: 'Text', media_ref: 'ignored' }),
            imageMessage({ media_ref: undefined }),
        ];

        expect(collectImageRefsNeedingHydration(messages)).toEqual([]);
    });

    it('skips locked images', () => {
        expect(collectImageRefsNeedingHydration([
            imageMessage({ media_state: 'locked' }),
        ])).toEqual([]);
    });

    it('deduplicates repeated refs', () => {
        expect(collectImageRefsNeedingHydration([
            imageMessage({ id: 1, media_ref: 'dup' }),
            imageMessage({ id: 2, media_ref: 'dup' }),
        ])).toEqual(['dup']);
    });

    it('returns empty for empty input', () => {
        expect(collectImageRefsNeedingHydration([])).toEqual([]);
    });
});
