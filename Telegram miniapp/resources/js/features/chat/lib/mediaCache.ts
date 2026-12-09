/**
 * Persistent chat-media cache backed by IndexedDB.
 *
 * Once an incoming photo/video/voice/document is downloaded, its bytes are kept
 * on-device keyed by Telegram user id + Core `media_ref`. On reload — even fully
 * offline — the media is served from here without re-downloading. A soft byte
 * budget keeps the store bounded via last-access LRU eviction.
 *
 * Blobs and their metadata live in two stores so eviction can scan sizes/dates
 * without reading the (large) blob payloads back into memory.
 *
 * Records without a user id (legacy v1 keys) are never read or written.
 */
const DB_NAME = 'nahsenas-chat-media';
const DB_VERSION = 2;
const BLOBS = 'blobs';
const META = 'meta';
const MAX_BYTES = 150 * 1024 * 1024; // ~150MB on-device budget

interface MetaRecord {
    key: string;
    userId: string;
    size: number;
    ts: number;
}

let dbPromise: Promise<IDBDatabase | null> | null = null;

function mediaCacheKey(userId: string, mediaRef: string): string {
    return `${userId}:${mediaRef}`;
}

function openDb(): Promise<IDBDatabase | null> {
    if (dbPromise) {
        return dbPromise;
    }
    dbPromise = new Promise((resolve) => {
        if (typeof indexedDB === 'undefined') {
            resolve(null);
            return;
        }
        let request: IDBOpenDBRequest;
        try {
            request = indexedDB.open(DB_NAME, DB_VERSION);
        } catch {
            resolve(null);
            return;
        }
        request.onupgradeneeded = () => {
            const db = request.result;
            // Drop legacy unscoped stores so v1 keys are never readable.
            if (db.objectStoreNames.contains(BLOBS)) {
                db.deleteObjectStore(BLOBS);
            }
            if (db.objectStoreNames.contains(META)) {
                db.deleteObjectStore(META);
            }
            db.createObjectStore(BLOBS, { keyPath: 'key' });
            const meta = db.createObjectStore(META, { keyPath: 'key' });
            meta.createIndex('ts', 'ts');
        };
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => resolve(null);
        request.onblocked = () => resolve(null);
    });
    return dbPromise;
}

function reqToPromise<T>(request: IDBRequest<T>): Promise<T> {
    return new Promise((resolve, reject) => {
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
    });
}

function txDone(txn: IDBTransaction): Promise<void> {
    return new Promise((resolve, reject) => {
        txn.oncomplete = () => resolve();
        txn.onerror = () => reject(txn.error);
        txn.onabort = () => reject(txn.error);
    });
}

/** Return the cached blob for a media_ref (and bump its LRU timestamp), or null. */
export async function getCachedMedia(userId: string, mediaRef: string): Promise<Blob | null> {
    if (!userId || !mediaRef) {
        return null;
    }
    const db = await openDb();
    if (!db) {
        return null;
    }
    const key = mediaCacheKey(userId, mediaRef);
    try {
        const txn = db.transaction([BLOBS, META], 'readwrite');
        const record = await reqToPromise<{ key: string; userId?: string; blob: Blob } | undefined>(
            txn.objectStore(BLOBS).get(key),
        );
        if (record?.blob && record.userId === userId) {
            const meta: MetaRecord = {
                key,
                userId,
                size: record.blob.size,
                ts: Date.now(),
            };
            txn.objectStore(META).put(meta);
            await txDone(txn);
            return record.blob;
        }
        await txDone(txn);
        return null;
    } catch {
        return null;
    }
}

/** Persist a downloaded media blob and enforce the byte budget. */
export async function putCachedMedia(userId: string, mediaRef: string, blob: Blob): Promise<void> {
    if (!userId || !mediaRef || blob.size === 0) {
        return;
    }
    const db = await openDb();
    if (!db) {
        return;
    }
    const key = mediaCacheKey(userId, mediaRef);
    try {
        const txn = db.transaction([BLOBS, META], 'readwrite');
        txn.objectStore(BLOBS).put({ key, userId, blob });
        txn.objectStore(META).put({
            key,
            userId,
            size: blob.size,
            ts: Date.now(),
        } satisfies MetaRecord);
        await txDone(txn);
        await evictIfNeeded(db);
    } catch {
        // Caching is best-effort; a failure just means a re-download later.
    }
}

export interface MediaCacheDebugEntry {
    key: string;
    userId: string;
    size: number;
    ts: number;
}

/** Debug-only: list media cache metadata (no blob reads). */
export async function debugListMediaCacheEntries(): Promise<{
    entries: MediaCacheDebugEntry[];
    totalBytes: number;
    maxBytes: number;
}> {
    const db = await openDb();
    if (!db) {
        return { entries: [], totalBytes: 0, maxBytes: MAX_BYTES };
    }

    try {
        const readTxn = db.transaction(META, 'readonly');
        const metas = await reqToPromise<MetaRecord[]>(readTxn.objectStore(META).getAll());
        await txDone(readTxn);

        const entries = metas.map((m) => ({
            key: m.key,
            userId: m.userId,
            size: m.size,
            ts: m.ts,
        }));
        const totalBytes = entries.reduce((sum, e) => sum + e.size, 0);

        return { entries, totalBytes, maxBytes: MAX_BYTES };
    } catch {
        return { entries: [], totalBytes: 0, maxBytes: MAX_BYTES };
    }
}

async function evictIfNeeded(db: IDBDatabase): Promise<void> {
    try {
        const readTxn = db.transaction(META, 'readonly');
        const metas = await reqToPromise<MetaRecord[]>(readTxn.objectStore(META).getAll());
        let total = metas.reduce((sum, m) => sum + m.size, 0);
        if (total <= MAX_BYTES) {
            return;
        }
        // Drop least-recently-used entries until back under budget.
        metas.sort((a, b) => a.ts - b.ts);
        const doomed: string[] = [];
        for (const meta of metas) {
            if (total <= MAX_BYTES) {
                break;
            }
            doomed.push(meta.key);
            total -= meta.size;
        }
        if (doomed.length === 0) {
            return;
        }
        const delTxn = db.transaction([BLOBS, META], 'readwrite');
        for (const key of doomed) {
            delTxn.objectStore(BLOBS).delete(key);
            delTxn.objectStore(META).delete(key);
        }
        await txDone(delTxn);
    } catch {
        // ignore eviction failures
    }
}
