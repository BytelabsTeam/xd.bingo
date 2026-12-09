import { beforeEach, describe, expect, it, vi } from 'vitest';

const apiRequest = vi.hoisted(() => vi.fn());

vi.mock('@/platform/api/client', () => ({
    apiRequest: (...args: unknown[]) => apiRequest(...args),
}));

vi.mock('@/platform/debug/debugLog', () => ({
    logDebug: vi.fn(),
}));

describe('notifyBotSessionOpen', () => {
    beforeEach(() => {
        apiRequest.mockReset();
        apiRequest.mockResolvedValue({ sent: true });
        vi.resetModules();
    });

    it('posts session-open once per page load', async () => {
        const { notifyBotSessionOpen, resetBotSessionOpenGuardForTests } = await import('./sessionOpen');
        resetBotSessionOpenGuardForTests();

        notifyBotSessionOpen();
        notifyBotSessionOpen();

        await Promise.resolve();

        expect(apiRequest).toHaveBeenCalledOnce();
        expect(apiRequest).toHaveBeenCalledWith(
            '/api/miniapp/session-open',
            { method: 'POST', body: '{}' },
        );
    });

    it('swallows request failures', async () => {
        apiRequest.mockRejectedValue(new Error('network'));
        const { notifyBotSessionOpen, resetBotSessionOpenGuardForTests } = await import('./sessionOpen');
        resetBotSessionOpenGuardForTests();

        expect(() => notifyBotSessionOpen()).not.toThrow();
        await Promise.resolve();
        expect(apiRequest).toHaveBeenCalledOnce();
    });
});
