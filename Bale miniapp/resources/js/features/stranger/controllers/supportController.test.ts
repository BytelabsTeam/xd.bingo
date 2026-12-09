import { beforeEach, describe, expect, it, vi } from 'vitest';

const apiPost = vi.fn();
const close = vi.fn();
const showToast = vi.fn();

let storeState: {
    supportContactLoading: boolean;
    setSupportContactLoading: (v: boolean) => void;
    showToast: (msg: string, kind: string) => void;
};

vi.mock('@/platform/api/client', () => ({
    apiPost: (...args: unknown[]) => apiPost(...args),
}));

vi.mock('@/platform/telegram/mockTelegramWebApp', () => ({
    resolveTelegramWebApp: () => ({ close }),
}));

vi.mock('../state/strangerStore', () => ({
    useStrangerStore: { getState: () => storeState },
}));

import { openSupport } from './supportController';

describe('openSupport', () => {
    beforeEach(() => {
        apiPost.mockReset();
        close.mockReset();
        showToast.mockReset();
        storeState = {
            supportContactLoading: false,
            setSupportContactLoading: vi.fn((v: boolean) => {
                storeState.supportContactLoading = v;
            }),
            showToast,
        };
    });

    it('closes the mini app to continue support in the bot', async () => {
        apiPost.mockResolvedValue({ close_miniapp: true, session_id: null });

        await openSupport();

        expect(apiPost).toHaveBeenCalledWith('/api/miniapp/stranger/support/contact');
        expect(close).toHaveBeenCalledOnce();
    });

    it('shows toast when close_miniapp is not available', async () => {
        apiPost.mockResolvedValue({ close_miniapp: false });

        await openSupport();

        expect(close).not.toHaveBeenCalled();
        expect(showToast).toHaveBeenCalledWith('نشست پشتیبانی در دسترس نیست.', 'error');
    });

    it('does not close and shows a toast on failure', async () => {
        apiPost.mockRejectedValue(new Error('boom'));

        await openSupport();

        expect(close).not.toHaveBeenCalled();
        expect(showToast).toHaveBeenCalledWith('boom', 'error');
        expect(storeState.setSupportContactLoading).toHaveBeenLastCalledWith(false);
    });

    it('shows generic toast for non-Error rejections', async () => {
        apiPost.mockRejectedValue('bad');

        await openSupport();

        expect(showToast).toHaveBeenCalledWith('خطا در ارتباط با پشتیبانی', 'error');
    });

    it('is a no-op while a request is already in flight', async () => {
        storeState.supportContactLoading = true;

        await openSupport();

        expect(apiPost).not.toHaveBeenCalled();
    });

    it('always clears loading flag', async () => {
        apiPost.mockResolvedValue({ close_miniapp: true });

        await openSupport();

        expect(storeState.setSupportContactLoading).toHaveBeenCalledWith(true);
        expect(storeState.setSupportContactLoading).toHaveBeenLastCalledWith(false);
    });
});
