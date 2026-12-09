import type { UserProfile } from '@/platform/api/types';

/** Soft TTL — stale entries are still shown instantly; callers revalidate in background. */
export const PROFILE_VIEW_CACHE_TTL_MS = 5 * 60 * 1000;

interface CacheEntry {
    profile: UserProfile;
    fetchedAt: number;
}

const cache = new Map<number, CacheEntry>();
const inflight = new Map<number | string, Promise<UserProfile>>();

export function getProfileViewCache(userId: number): UserProfile | null {
    if (!userId) {
        return null;
    }
    return cache.get(userId)?.profile ?? null;
}

export function putProfileViewCache(userId: number, profile: UserProfile): void {
    if (!userId || !profile.user_id) {
        return;
    }
    cache.set(userId, { profile, fetchedAt: Date.now() });
}

export function removeProfileViewCache(userId: number): void {
    if (!userId) {
        return;
    }
    cache.delete(userId);
    inflight.delete(userId);
}

/** Drop cached own profile + cancel in-flight `own` / userId fetches after a local edit. */
export function invalidateOwnProfileView(userId: number): void {
    removeProfileViewCache(userId);
    inflight.delete('own');
    if (userId) {
        inflight.delete(userId);
    }
}

export function isProfileViewCacheFresh(userId: number): boolean {
    const entry = cache.get(userId);
    if (!entry) {
        return false;
    }
    return Date.now() - entry.fetchedAt < PROFILE_VIEW_CACHE_TTL_MS;
}

export function clearProfileViewCache(): void {
    cache.clear();
    inflight.clear();
}

/** Coalesce concurrent fetches for the same dedupe key within a session. */
export function dedupeProfileFetch<T extends UserProfile>(
    dedupeKey: number | string,
    factory: () => Promise<T>,
): Promise<T> {
    const existing = inflight.get(dedupeKey);
    if (existing) {
        return existing as Promise<T>;
    }

    const promise = factory().finally(() => {
        if (inflight.get(dedupeKey) === promise) {
            inflight.delete(dedupeKey);
        }
    });

    inflight.set(dedupeKey, promise);
    return promise;
}
