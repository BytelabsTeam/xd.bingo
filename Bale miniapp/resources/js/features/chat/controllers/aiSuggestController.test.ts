import { beforeEach, describe, expect, it, vi } from 'vitest';

const suggestReply = vi.fn();
const showToast = vi.fn();

vi.mock('../api', () => ({
    chatApi: {
        suggestReply: (...args: unknown[]) => suggestReply(...args),
    },
}));

vi.mock('@/features/stranger/state/strangerStore', () => ({
    useStrangerStore: {
        getState: () => ({ showToast }),
    },
}));

vi.mock('@/platform/api/client', () => ({
    ApiError: class ApiError extends Error {
        constructor(message: string) {
            super(message);
        }
    },
}));

import { ApiError } from '@/platform/api/client';
import { fetchAiSuggestReply } from '../controllers/aiSuggestController';

describe('fetchAiSuggestReply', () => {
    beforeEach(() => {
        suggestReply.mockReset();
        showToast.mockReset();
    });

    it('returns trimmed suggestion text', async () => {
        suggestReply.mockResolvedValue('  سلام!  ');

        await expect(fetchAiSuggestReply(7)).resolves.toBe('سلام!');
    });

    it('returns empty string for invalid session id without calling api', async () => {
        await expect(fetchAiSuggestReply(0)).resolves.toBe('');
        await expect(fetchAiSuggestReply(Number.NaN)).resolves.toBe('');
        expect(suggestReply).not.toHaveBeenCalled();
    });

    it('returns empty string when core sends blank text', async () => {
        suggestReply.mockResolvedValue('   ');

        await expect(fetchAiSuggestReply(7)).resolves.toBe('');
    });

    it('shows toast and rethrows ApiError', async () => {
        suggestReply.mockRejectedValue(new ApiError('سکه کافی نیست', 402));

        await expect(fetchAiSuggestReply(7)).rejects.toThrow('سکه کافی نیست');
        expect(showToast).toHaveBeenCalledWith('سکه کافی نیست', 'error');
    });

    it('rethrows non-ApiError without toast', async () => {
        suggestReply.mockRejectedValue(new Error('network'));

        await expect(fetchAiSuggestReply(7)).rejects.toThrow('network');
        expect(showToast).not.toHaveBeenCalled();
    });
});
