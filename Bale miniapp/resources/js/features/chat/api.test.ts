import { beforeEach, describe, expect, it, vi } from 'vitest';

const apiPost = vi.fn();

vi.mock('@/platform/api/client', () => ({
    apiPost: (...args: unknown[]) => apiPost(...args),
    apiGet: vi.fn(),
    apiRequest: vi.fn(),
    apiUploadForm: vi.fn(),
    apiFetchBlob: vi.fn(),
    apiFetchBlobWithProgress: vi.fn(),
    streamResponseToBlob: vi.fn(),
    getAuthToken: () => 'test-token',
}));

vi.mock('@/platform/api/endpoints', () => ({
    CHAT_API: '/api/chat',
    CHAT_PRESENCE_API: '/api/miniapp/chat',
    CORE_API: 'http://localhost:8093/api',
}));

import { chatApi } from './api';

describe('chatApi.suggestReply', () => {
    beforeEach(() => {
        apiPost.mockReset();
    });

    it('reads nested data.text from envelope', async () => {
        apiPost.mockResolvedValue({ data: { text: '  پیشنهاد  ' } });

        await expect(chatApi.suggestReply(12)).resolves.toBe('  پیشنهاد  ');
    });

    it('falls back to top-level text', async () => {
        apiPost.mockResolvedValue({ text: 'سلام' });

        await expect(chatApi.suggestReply(12)).resolves.toBe('سلام');
    });

    it('returns empty string for unexpected shapes', async () => {
        apiPost.mockResolvedValue({});

        await expect(chatApi.suggestReply(12)).resolves.toBe('');
    });
});
