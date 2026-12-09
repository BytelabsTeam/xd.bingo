import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { TOKEN_USER_KEY } from '@/platform/api/endpoints';
import { getTelegramViewerId } from './viewerId';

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

describe('getTelegramViewerId', () => {
    let session: Storage;
    let local: Storage;

    beforeEach(() => {
        session = createMemoryStorage();
        local = createMemoryStorage();
        vi.stubGlobal('sessionStorage', session);
        vi.stubGlobal('localStorage', local);
    });

    afterEach(() => {
        vi.unstubAllGlobals();
    });

    it('returns the token-bound Telegram user id', () => {
        session.setItem(TOKEN_USER_KEY, '12345');
        expect(getTelegramViewerId()).toBe('12345');
    });

    it('prefers localStorage over sessionStorage', () => {
        local.setItem(TOKEN_USER_KEY, 'local-id');
        session.setItem(TOKEN_USER_KEY, 'session-id');
        expect(getTelegramViewerId()).toBe('local-id');
    });

    it('returns empty string when no token user is set', () => {
        expect(getTelegramViewerId()).toBe('');
    });
});
