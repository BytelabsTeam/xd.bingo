import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { getCachedMedia, putCachedMedia } from './mediaCache';

describe('mediaCache', () => {
    beforeEach(() => {
        vi.stubGlobal('indexedDB', undefined);
    });

    afterEach(() => {
        vi.unstubAllGlobals();
    });

    it('returns null when userId is empty', async () => {
        await putCachedMedia('', 'media-ref-1', new Blob(['x']));
        expect(await getCachedMedia('', 'media-ref-1')).toBeNull();
        expect(await getCachedMedia('user-a', '')).toBeNull();
    });

    it('returns null when IndexedDB is unavailable', async () => {
        await putCachedMedia('user-a', 'media-ref-1', new Blob(['hello']));
        expect(await getCachedMedia('user-a', 'media-ref-1')).toBeNull();
        expect(await getCachedMedia('user-b', 'media-ref-1')).toBeNull();
    });
});
