import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import {
    clearAuthToken,
    configureApiClient,
    ensureAuthenticated,
    getAuthToken,
    setToken,
} from './client';
import { AUTH_URL, TOKEN_KEY, TOKEN_USER_KEY } from './endpoints';

function createMemoryStorage(): Storage {
    const map = new Map<string, string>();
    return {
        get length() {
            return map.size;
        },
        clear: () => map.clear(),
        getItem: (key: string) => map.get(key) ?? null,
        key: (index: number) => [...map.keys()][index] ?? null,
        removeItem: (key: string) => {
            map.delete(key);
        },
        setItem: (key: string, value: string) => {
            map.set(key, value);
        },
    };
}

function authSuccessResponse(token: string): Response {
    return new Response(
        JSON.stringify({
            success: true,
            data: { token, member: { is_beta: false, is_admin: false } },
        }),
        {
            status: 200,
            headers: { 'Content-Type': 'application/json' },
        },
    );
}

function countAuthPosts(fetchMock: ReturnType<typeof vi.fn>): number {
    return fetchMock.mock.calls.filter(([url]) => String(url) === AUTH_URL).length;
}

describe('ensureAuthenticated mint dedupe', () => {
    let session: Storage;
    let local: Storage;
    let fetchMock: ReturnType<typeof vi.fn>;

    beforeEach(() => {
        session = createMemoryStorage();
        local = createMemoryStorage();
        vi.stubGlobal('sessionStorage', session);
        vi.stubGlobal('localStorage', local);
        vi.stubGlobal('window', globalThis);
        (globalThis as { __MINIAPP_CONFIG__?: { telegramMock: boolean; devUserId: string } }).__MINIAPP_CONFIG__ = {
            telegramMock: true,
            devUserId: '123456789',
        };

        configureApiClient({
            getInitData: () => 'query_id=AA&user=%7B%22id%22%3A123456789%7D',
            getDevUserId: () => '123456789',
        });

        fetchMock = vi.fn();
        vi.stubGlobal('fetch', fetchMock);
    });

    afterEach(() => {
        clearAuthToken();
        delete (globalThis as { __MINIAPP_CONFIG__?: unknown }).__MINIAPP_CONFIG__;
        vi.unstubAllGlobals();
        vi.restoreAllMocks();
    });

    it('coalesces parallel callers into one POST /api/auth/telegram', async () => {
        let release!: (value: Response) => void;
        const gate = new Promise<Response>((resolve) => {
            release = resolve;
        });
        fetchMock.mockImplementation(() => gate);

        const pending = Promise.all([
            ensureAuthenticated(),
            ensureAuthenticated(),
            ensureAuthenticated(),
        ]);

        await vi.waitFor(() => {
            expect(countAuthPosts(fetchMock)).toBe(1);
        });

        release(authSuccessResponse('tok-shared'));
        await pending;

        expect(countAuthPosts(fetchMock)).toBe(1);
        expect(getAuthToken()).toBe('tok-shared');
    });

    it('skips mint when a token is already stored', async () => {
        fetchMock.mockResolvedValue(authSuccessResponse('tok-first'));
        await ensureAuthenticated();
        expect(countAuthPosts(fetchMock)).toBe(1);

        await ensureAuthenticated();
        expect(countAuthPosts(fetchMock)).toBe(1);
        expect(getAuthToken()).toBe('tok-first');
    });

    it('mints again after the token is cleared', async () => {
        fetchMock
            .mockResolvedValueOnce(authSuccessResponse('tok-a'))
            .mockResolvedValueOnce(authSuccessResponse('tok-b'));

        await ensureAuthenticated();
        expect(getAuthToken()).toBe('tok-a');

        clearAuthToken();
        expect(getAuthToken()).toBe('');
        expect(local.getItem(TOKEN_KEY)).toBeNull();
        expect(session.getItem(TOKEN_KEY)).toBeNull();

        await ensureAuthenticated();
        expect(countAuthPosts(fetchMock)).toBe(2);
        expect(getAuthToken()).toBe('tok-b');
    });

    it('persists token in localStorage and skips remint after session wipe', async () => {
        fetchMock.mockResolvedValue(authSuccessResponse('tok-durable'));
        await ensureAuthenticated();
        expect(local.getItem(TOKEN_KEY)).toBe('tok-durable');
        expect(session.getItem(TOKEN_KEY)).toBe('tok-durable');

        session.clear();
        expect(session.getItem(TOKEN_KEY)).toBeNull();
        expect(getAuthToken()).toBe('tok-durable');

        await ensureAuthenticated();
        expect(countAuthPosts(fetchMock)).toBe(1);
        expect(session.getItem(TOKEN_KEY)).toBe('tok-durable');
    });

    it('migrates session-only token into localStorage on read', async () => {
        session.setItem(TOKEN_KEY, 'tok-session');
        session.setItem(TOKEN_USER_KEY, '123456789');
        expect(local.getItem(TOKEN_KEY)).toBeNull();

        expect(getAuthToken()).toBe('tok-session');
        expect(local.getItem(TOKEN_KEY)).toBe('tok-session');
        expect(local.getItem(TOKEN_USER_KEY)).toBe('123456789');

        await ensureAuthenticated();
        expect(countAuthPosts(fetchMock)).toBe(0);
    });
});

describe('ensureAuthenticated production token binding', () => {
    let session: Storage;
    let local: Storage;
    let fetchMock: ReturnType<typeof vi.fn>;
    const realTelegramUserId = '987654321';
    const fakeDevUserId = '123456789';
    const initData = `user=${encodeURIComponent(JSON.stringify({ id: Number(realTelegramUserId) }))}`;

    beforeEach(() => {
        session = createMemoryStorage();
        local = createMemoryStorage();
        vi.stubGlobal('sessionStorage', session);
        vi.stubGlobal('localStorage', local);
        vi.stubGlobal('window', globalThis);
        (globalThis as { __MINIAPP_CONFIG__?: { telegramMock?: boolean } }).__MINIAPP_CONFIG__ = {
            telegramMock: false,
        };
        (globalThis as { Telegram?: { WebApp: { initData: string } } }).Telegram = {
            WebApp: { initData },
        };

        configureApiClient({
            getInitData: () => initData,
            // Mimic production: getDevTelegramUserId is always truthy (default fake id).
            getDevUserId: () => fakeDevUserId,
        });

        fetchMock = vi.fn().mockResolvedValue(authSuccessResponse('tok-prod'));
        vi.stubGlobal('fetch', fetchMock);
    });

    afterEach(() => {
        clearAuthToken();
        delete (globalThis as { __MINIAPP_CONFIG__?: unknown }).__MINIAPP_CONFIG__;
        delete (globalThis as { Telegram?: unknown }).Telegram;
        vi.unstubAllGlobals();
        vi.restoreAllMocks();
    });

    it('binds the token to the real Telegram user id, not the fake dev id', async () => {
        await ensureAuthenticated();
        expect(getAuthToken()).toBe('tok-prod');
        expect(local.getItem(TOKEN_USER_KEY)).toBe(realTelegramUserId);
        expect(session.getItem(TOKEN_USER_KEY)).toBe(realTelegramUserId);
        expect(local.getItem(TOKEN_USER_KEY)).not.toBe(fakeDevUserId);
    });

    it('does not remint on subsequent ensureAuthenticated calls', async () => {
        await ensureAuthenticated();
        await ensureAuthenticated();
        await ensureAuthenticated();
        expect(countAuthPosts(fetchMock)).toBe(1);
    });

    it('clears both storages and remints on Telegram identity mismatch', async () => {
        setToken('tok-other', '111');
        expect(local.getItem(TOKEN_KEY)).toBe('tok-other');

        await ensureAuthenticated();
        expect(countAuthPosts(fetchMock)).toBe(1);
        expect(getAuthToken()).toBe('tok-prod');
        expect(local.getItem(TOKEN_USER_KEY)).toBe(realTelegramUserId);
    });
});
