import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { TOKEN_USER_KEY } from '@/platform/api/endpoints';
import {
    clearChatCache,
    loadCachedInbox,
    loadCachedMessages,
    loadCachedViewerId,
    loadDeletedSinceMs,
    loadEditedSinceMs,
    saveCachedInbox,
    saveCachedMessages,
    saveCachedViewerId,
    saveDeletedSinceMs,
    saveEditedSinceMs,
} from './cache';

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

describe('chat localStorage cache scoping', () => {
    let local: Storage;
    let session: Storage;

    beforeEach(() => {
        local = createMemoryStorage();
        session = createMemoryStorage();
        vi.stubGlobal('localStorage', local);
        vi.stubGlobal('sessionStorage', session);
    });

    afterEach(() => {
        vi.unstubAllGlobals();
    });

    it('does not read or write without a Telegram viewer id', () => {
        saveCachedInbox([{ session_id: 1, unread_count: 1 } as never]);
        expect(loadCachedInbox()).toEqual([]);
        expect(local.length).toBe(0);
    });

    it('isolates inbox between Telegram users', () => {
        session.setItem(TOKEN_USER_KEY, 'user-a');
        saveCachedInbox([{ session_id: 10, unread_count: 2 } as never]);

        session.setItem(TOKEN_USER_KEY, 'user-b');
        expect(loadCachedInbox()).toEqual([]);
        saveCachedInbox([{ session_id: 20, unread_count: 0 } as never]);

        session.setItem(TOKEN_USER_KEY, 'user-a');
        expect(loadCachedInbox()).toEqual([{ session_id: 10, unread_count: 2 }]);
    });

    it('ignores legacy unscoped keys', () => {
        session.setItem(TOKEN_USER_KEY, 'user-a');
        local.setItem('nahsenas_chat_inbox', JSON.stringify([{ session_id: 99 }]));
        local.setItem('nahsenas_chat_msgs_5', JSON.stringify([{ id: 1 }]));
        local.setItem('nahsenas_chat_viewer_id', '42');

        expect(loadCachedInbox()).toEqual([]);
        expect(loadCachedMessages(5)).toEqual([]);
        expect(loadCachedViewerId()).toBeNull();
    });

    it('scopes Core viewer id under the Telegram user', () => {
        session.setItem(TOKEN_USER_KEY, 'user-a');
        saveCachedViewerId(42);
        expect(loadCachedViewerId()).toBe(42);
        expect(local.getItem('nahsenas_chat:user-a:viewer_id')).toBe('42');

        session.setItem(TOKEN_USER_KEY, 'user-b');
        expect(loadCachedViewerId()).toBeNull();
    });

    it('clearChatCache only removes the current user keys', () => {
        session.setItem(TOKEN_USER_KEY, 'user-a');
        saveCachedMessages(1, [{ id: 1, body: 'hi' } as never]);
        session.setItem(TOKEN_USER_KEY, 'user-b');
        saveCachedMessages(1, [{ id: 2, body: 'yo' } as never]);

        clearChatCache();
        expect(loadCachedMessages(1)).toEqual([]);

        session.setItem(TOKEN_USER_KEY, 'user-a');
        expect(loadCachedMessages(1)).toEqual([{ id: 1, body: 'hi' }]);
    });

    it('persists deletedSince cursor per session and Telegram user', () => {
        session.setItem(TOKEN_USER_KEY, 'user-a');
        expect(loadDeletedSinceMs(7)).toBe(0);
        saveDeletedSinceMs(7, 1721300000123);
        expect(loadDeletedSinceMs(7)).toBe(1721300000123);
        expect(local.getItem('nahsenas_chat:user-a:deleted_since_7')).toBe('1721300000123');

        session.setItem(TOKEN_USER_KEY, 'user-b');
        expect(loadDeletedSinceMs(7)).toBe(0);
    });

    it('persists editedSince cursor per session and Telegram user', () => {
        session.setItem(TOKEN_USER_KEY, 'user-a');
        expect(loadEditedSinceMs(7)).toBe(0);
        saveEditedSinceMs(7, 1721300000456);
        expect(loadEditedSinceMs(7)).toBe(1721300000456);
        expect(local.getItem('nahsenas_chat:user-a:edited_since_7')).toBe('1721300000456');

        session.setItem(TOKEN_USER_KEY, 'user-b');
        expect(loadEditedSinceMs(7)).toBe(0);
    });
});
