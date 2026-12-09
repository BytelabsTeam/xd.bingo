import { describe, expect, it, vi, beforeEach, afterEach } from 'vitest';
import { ChatMediaDownloadError, downloadChatMediaImage } from '@/lib/chat-media-download';

vi.mock('@/lib/auth', () => ({
    getToken: () => 'test-token',
}));

describe('chat-media-download', () => {
    const originalFetch = globalThis.fetch;

    beforeEach(() => {
        vi.restoreAllMocks();
    });

    afterEach(() => {
        globalThis.fetch = originalFetch;
    });

    it('throws ChatMediaDownloadError on non-ok response', async () => {
        globalThis.fetch = vi.fn().mockResolvedValue({
            ok: false,
            status: 403,
        }) as unknown as typeof fetch;

        await expect(downloadChatMediaImage('https://example.com/photo.jpg')).rejects.toBeInstanceOf(
            ChatMediaDownloadError,
        );
    });

    it('sends bearer auth header', async () => {
        globalThis.fetch = vi.fn().mockResolvedValue({
            ok: true,
            headers: new Headers({ 'Content-Type': 'image/jpeg' }),
            blob: async () => new Blob(['x'], { type: 'image/jpeg' }),
        }) as unknown as typeof fetch;

        await downloadChatMediaImage('https://example.com/photo.jpg');

        expect(globalThis.fetch).toHaveBeenCalledWith(
            'https://example.com/photo.jpg',
            expect.objectContaining({
                headers: expect.objectContaining({
                    Authorization: 'Bearer test-token',
                }),
            }),
        );
    });
});
