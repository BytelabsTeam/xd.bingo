/**
 * IndexedDB cache for list payloads (Discovery page 1, AI Match) keyed by viewer + namespace.
 * Entries expire when `expires_at` from the Core API passes.
 */

const DB_NAME = 'nahsenas-list-cache';
const DB_VERSION = 2;
const STORE = 'entries';

export const LIST_CACHE_NS = {
    discoveryPage1: 'discovery-page1',
    aiMatch: 'ai-match',
} as const;

export type ListCacheNamespace = (typeof LIST_CACHE_NS)[keyof typeof LIST_CACHE_NS];

interface CacheRecord<T> {
    key: string;
    payload: T;
    expiresAt: string;
    savedAt: number;
}

let dbPromise: Promise<IDBDatabase | null> | null = null;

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
            // Wipe on upgrade so any accidental empty/`anon` keys disappear.
            if (db.objectStoreNames.contains(STORE)) {
                db.deleteObjectStore(STORE);
            }
            db.createObjectStore(STORE, { keyPath: 'key' });
        };
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => resolve(null);
        request.onblocked = () => resolve(null);
    });

    return dbPromise;
}

function cacheKey(viewerId: string, namespace: ListCacheNamespace): string {
    return `${viewerId}:${namespace}`;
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

export function isCacheValid(expiresAt: string | undefined | null): boolean {
    if (!expiresAt) {
        return false;
    }

    const ends = new Date(expiresAt).getTime();
    return Number.isFinite(ends) && ends > Date.now();
}

/** True when `expires_at` is missing or in the past (shared by IDB + in-memory prehydrate). */
export function isListPayloadExpired(expiresAt: string | undefined | null): boolean {
    return !isCacheValid(expiresAt);
}

/**
 * Clear list-cache entries for a viewer. Pass a namespace to clear one key,
 * or omit to clear both Discovery and AI Match for that viewer.
 */
export async function clearListCache(
    viewerId: string,
    namespace?: ListCacheNamespace,
): Promise<void> {
    if (!viewerId) {
        return;
    }

    const db = await openDb();
    if (!db) {
        return;
    }

    const keys = namespace
        ? [cacheKey(viewerId, namespace)]
        : Object.values(LIST_CACHE_NS).map((ns) => cacheKey(viewerId, ns));

    try {
        const txn = db.transaction(STORE, 'readwrite');
        const store = txn.objectStore(STORE);
        for (const key of keys) {
            store.delete(key);
        }
        await txDone(txn);
    } catch {
        // non-fatal
    }
}

export async function getListCache<T>(
    viewerId: string,
    namespace: ListCacheNamespace,
): Promise<T | null> {
    if (!viewerId) {
        return null;
    }

    const db = await openDb();
    if (!db) {
        return null;
    }

    try {
        const txn = db.transaction(STORE, 'readonly');
        const record = await reqToPromise(
            txn.objectStore(STORE).get(cacheKey(viewerId, namespace)) as IDBRequest<CacheRecord<T> | undefined>,
        );
        await txDone(txn);

        if (!record || !isCacheValid(record.expiresAt)) {
            return null;
        }

        return record.payload;
    } catch {
        return null;
    }
}

export async function putListCache<T>(
    viewerId: string,
    namespace: ListCacheNamespace,
    payload: T,
    expiresAt: string,
): Promise<void> {
    if (!viewerId || !isCacheValid(expiresAt)) {
        return;
    }

    const db = await openDb();
    if (!db) {
        return;
    }

    const record: CacheRecord<T> = {
        key: cacheKey(viewerId, namespace),
        payload,
        expiresAt,
        savedAt: Date.now(),
    };

    try {
        const txn = db.transaction(STORE, 'readwrite');
        txn.objectStore(STORE).put(record);
        await txDone(txn);
    } catch {
        // non-fatal
    }
}

export interface ListCacheDebugEntry {
    key: string;
    expiresAt: string;
    savedAt: number;
    valid: boolean;
    payloadPreview: string;
    payloadBytes: number;
}

/** Debug-only: list all IndexedDB list-cache entries with size preview. */
export async function debugListListCacheEntries(): Promise<ListCacheDebugEntry[]> {
    const db = await openDb();
    if (!db) {
        return [];
    }

    try {
        const txn = db.transaction(STORE, 'readonly');
        const records = await reqToPromise(
            txn.objectStore(STORE).getAll() as IDBRequest<CacheRecord<unknown>[]>,
        );
        await txDone(txn);

        return records.map((record) => {
            let payloadPreview = '';
            let payloadBytes = 0;
            try {
                const json = JSON.stringify(record.payload);
                payloadBytes = json.length;
                payloadPreview = json.length > 200 ? `${json.slice(0, 200)}…` : json;
            } catch {
                payloadPreview = '[unserializable]';
            }

            return {
                key: record.key,
                expiresAt: record.expiresAt,
                savedAt: record.savedAt,
                valid: isCacheValid(record.expiresAt),
                payloadPreview,
                payloadBytes,
            };
        });
    } catch {
        return [];
    }
}

export async function patchListCache<T>(
    viewerId: string,
    namespace: ListCacheNamespace,
    updater: (current: T) => T,
): Promise<void> {
    if (!viewerId) {
        return;
    }

    const db = await openDb();
    if (!db) {
        return;
    }

    try {
        const txn = db.transaction(STORE, 'readwrite');
        const store = txn.objectStore(STORE);
        const key = cacheKey(viewerId, namespace);
        const record = await reqToPromise(store.get(key) as IDBRequest<CacheRecord<T> | undefined>);

        if (!record || !isCacheValid(record.expiresAt)) {
            await txDone(txn);
            return;
        }

        record.payload = updater(record.payload);
        record.savedAt = Date.now();
        store.put(record);
        await txDone(txn);
    } catch {
        // non-fatal
    }
}
