import { debugListChatCacheKeys } from '@/features/chat/lib/cache';
import { debugListMediaCacheEntries } from '@/features/chat/lib/mediaCache';
import { debugListListCacheEntries } from '@/platform/lib/listCache';

export interface StorageSnapshot {
    listCache: Awaited<ReturnType<typeof debugListListCacheEntries>>;
    mediaCache: Awaited<ReturnType<typeof debugListMediaCacheEntries>>;
    localStorage: ReturnType<typeof debugListChatCacheKeys>;
    capturedAt: string;
}

export async function captureStorageSnapshot(): Promise<StorageSnapshot> {
    const [listCache, mediaCache] = await Promise.all([
        debugListListCacheEntries(),
        debugListMediaCacheEntries(),
    ]);

    return {
        listCache,
        mediaCache,
        localStorage: debugListChatCacheKeys(),
        capturedAt: new Date().toISOString(),
    };
}
