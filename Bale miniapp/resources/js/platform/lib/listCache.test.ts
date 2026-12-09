import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import {
    clearListCache,
    getListCache,
    isCacheValid,
    isListPayloadExpired,
    LIST_CACHE_NS,
    putListCache,
} from '@/platform/lib/listCache';

describe('isCacheValid', () => {
    it('returns false for missing or past expiry', () => {
        expect(isCacheValid(undefined)).toBe(false);
        expect(isCacheValid(null)).toBe(false);
        expect(isCacheValid('')).toBe(false);
        expect(isCacheValid('2000-01-01T00:00:00Z')).toBe(false);
    });

    it('returns true when expires_at is in the future', () => {
        const future = new Date(Date.now() + 60_000).toISOString();
        expect(isCacheValid(future)).toBe(true);
    });
});

describe('isListPayloadExpired', () => {
    it('is the inverse of isCacheValid', () => {
        expect(isListPayloadExpired(undefined)).toBe(true);
        expect(isListPayloadExpired('2000-01-01T00:00:00Z')).toBe(true);
        const future = new Date(Date.now() + 60_000).toISOString();
        expect(isListPayloadExpired(future)).toBe(false);
    });
});

describe('listCache IndexedDB', () => {
    const viewerId = 'test-viewer-42';
    const namespace = LIST_CACHE_NS.discoveryPage1;
    const payload = { users: [{ user_id: 1 }], meta: { current_page: 1, last_page: 1 } };
    const expiresAt = new Date(Date.now() + 3_600_000).toISOString();

    beforeEach(() => {
        vi.stubGlobal('indexedDB', undefined);
    });

    afterEach(() => {
        vi.unstubAllGlobals();
    });

    it('returns null when IndexedDB is unavailable', async () => {
        await putListCache(viewerId, namespace, payload, expiresAt);
        expect(await getListCache(viewerId, namespace)).toBeNull();
    });

    it('returns null when viewer id is empty', async () => {
        await putListCache('', namespace, payload, expiresAt);
        expect(await getListCache('', namespace)).toBeNull();
    });

    it('clearListCache is a no-op when IndexedDB is unavailable', async () => {
        await expect(clearListCache(viewerId)).resolves.toBeUndefined();
        await expect(clearListCache(viewerId, LIST_CACHE_NS.aiMatch)).resolves.toBeUndefined();
        await expect(clearListCache('')).resolves.toBeUndefined();
    });
});
