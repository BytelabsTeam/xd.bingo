import { apiGet, apiPost, apiPut } from '@/platform/api/client';
import {
    mapDiscoveryFilters,
    mapDiscoveryListMeta,
    mapDiscoveryPage,
} from '@/platform/api/coreMappers';
import type { DiscoveryFilters, PaginatedMeta, UserListItem } from '@/platform/api/types';
import { logDebug } from '@/platform/debug/debugLog';
import { isListPayloadExpired, LIST_CACHE_NS, putListCache } from '@/platform/lib/listCache';
import { getTelegramViewerId } from '@/platform/lib/viewerId';
import {
    clearDiscoveryResumeIfPeriodEnded,
    clearDiscoveryResumePosition,
    getDiscoveryResumeTarget,
    isDiscoveryResumePeriodStale,
    syncDiscoveryResumeExpiresAt,
} from '../helpers/gridDiscoveryScroll';
import { useStrangerStore } from '../state/strangerStore';

export interface DiscoveryPage1Cache {
    users: UserListItem[];
    meta: PaginatedMeta;
    period_id?: string;
    expires_at: string;
    exhausted?: boolean;
}

export interface LoadUsersPageOptions {
    /** Kept for call-site compatibility; discovery page-1 never paints from IndexedDB. */
    skipCache?: boolean;
}

/** Session dedupe for POST /discovery/seen (contract 8.0.0). */
const discoverySeenPostedIds = new Set<number>();

/** @internal test helper */
export function resetDiscoverySeenIdsForTests(): void {
    discoverySeenPostedIds.clear();
}

/**
 * True when the in-memory discovery payload should be treated as stale.
 * Contract 8.0.0: active feed has `expires_at: null` and stays until exhausted — not expired.
 * Only a concrete past `expires_at` (cooldown ended) counts as expired.
 */
export function isDiscoveryPeriodExpired(): boolean {
    const expiresAt = useStrangerStore.getState().discoveryExpiresAt;
    if (!expiresAt) {
        return false;
    }
    return isListPayloadExpired(expiresAt);
}

function applyDiscoveryMetaFields(fields: {
    expires_at?: string | null;
    exhausted?: boolean;
    filters?: DiscoveryFilters | null;
}): void {
    const store = useStrangerStore.getState();
    if (fields.expires_at !== undefined) {
        store.setDiscoveryExpiresAt(fields.expires_at);
    }
    if (typeof fields.exhausted === 'boolean') {
        store.setDiscoveryExhausted(fields.exhausted);
    }
    if (fields.filters !== undefined) {
        store.setDiscoveryFilters(fields.filters);
    }
}

/** Fetch Discovery list meta (exhausted + stored filters + cooldown TTL). */
export async function loadDiscoveryMeta(): Promise<void> {
    const store = useStrangerStore.getState();
    try {
        const raw = await apiGet<Record<string, unknown>>('/discovery/meta');
        const meta = mapDiscoveryListMeta(raw);
        applyDiscoveryMetaFields({
            expires_at: meta.expires_at,
            exhausted: meta.exhausted,
            filters: meta.filters,
        });
        if (meta.exhausted) {
            store.setUsers([], false);
            store.setUsersPagination(1, 1);
        }
    } catch (err) {
        logDebug('error', 'discovery', 'loadDiscoveryMeta failed', {
            error: err instanceof Error ? err.message : String(err),
        });
        throw err;
    }
}

/**
 * Load discovery list from the network.
 * Page 1 never paints IndexedDB (network-first); successful responses with a TTL are still written to IDB.
 */
export async function loadUsersPage(
    append = false,
    _options?: LoadUsersPageOptions,
): Promise<void> {
    const store = useStrangerStore.getState();
    if (store.usersLoading) {
        return;
    }
    if (append && store.usersCurrentPage >= store.usersLastPage) {
        return;
    }

    const targetPage = append ? store.usersCurrentPage + 1 : 1;
    const viewerId = getTelegramViewerId();

    if (!append) {
        store.setUsersLoading(true);
        logDebug('info', 'cache', 'Discovery list network-first — loading', {
            viewerId,
            page: targetPage,
        });
    } else {
        store.setUsersLoading(true);
    }

    try {
        const raw = await apiGet<Record<string, unknown>>(`/discovery/list?page=${targetPage}`);
        const data = mapDiscoveryPage(raw);

        applyDiscoveryMetaFields({
            expires_at: data.expires_at,
            exhausted: data.exhausted,
            filters: data.filters,
        });

        if (data.exhausted && !append) {
            store.setUsers([], false);
            store.setUsersPagination(1, 1);
        } else {
            store.setUsers(data.users, append);
            for (const user of data.users) {
                if (user.user_id > 0 && typeof user.liked === 'boolean') {
                    store.setLikeStatus(user.user_id, user.liked);
                }
            }
            const currentPage = data.meta.current_page || targetPage;
            const lastPage = data.meta.last_page || 1;
            store.setUsersPagination(currentPage, lastPage);
        }

        // Contract 8.0.0 active feed: expires_at is null — skip IDB (needs a concrete TTL).
        if (!append && viewerId && data.expires_at && !data.exhausted) {
            await putListCache<DiscoveryPage1Cache>(
                viewerId,
                LIST_CACHE_NS.discoveryPage1,
                {
                    users: data.users,
                    meta: data.meta,
                    period_id: data.period_id,
                    expires_at: data.expires_at,
                    exhausted: data.exhausted,
                },
                data.expires_at,
            );
            logDebug('info', 'cache', 'Discovery list cached', {
                viewerId,
                usersCount: data.users.length,
                expires_at: data.expires_at,
            });
        }

    } catch (err) {
        logDebug('error', 'discovery', 'loadUsersPage failed', {
            page: targetPage,
            error: err instanceof Error ? err.message : String(err),
        });
        store.showToast(err instanceof Error ? err.message : 'خطا', 'error');
    } finally {
        store.setUsersLoading(false);
        store.setUsersRefreshing(false);
    }
}

/** Persist Discovery filters then refetch list (and remount deck). */
export async function applyDiscoveryFilters(filters: DiscoveryFilters): Promise<void> {
    const store = useStrangerStore.getState();
    try {
        const raw = await apiPut<Record<string, unknown>>('/discovery/filters', filters);
        const next = mapDiscoveryFilters(raw.filters !== undefined ? raw.filters : filters);
        store.setDiscoveryFilters(next);
        clearDiscoveryResumePosition();
        store.bumpDiscoveryDeckEpoch();
        await loadUsersPage(false, { skipCache: true });
    } catch (err) {
        logDebug('error', 'discovery', 'applyDiscoveryFilters failed', {
            error: err instanceof Error ? err.message : String(err),
        });
        throw err;
    }
}

/** Clear stored Discovery filters (all null) then refetch. */
export async function clearDiscoveryFilters(): Promise<void> {
    await applyDiscoveryFilters({
        age_min: null,
        age_max: null,
        province_id: null,
        city_id: null,
    });
}

/**
 * Record that the viewer actually saw a Discovery card (contract 8.0.0).
 * Soft-fail; deduped per session so remount/resume does not re-post.
 */
export async function markDiscoverySeen(userId: number): Promise<void> {
    if (!Number.isFinite(userId) || userId <= 0) {
        return;
    }
    if (discoverySeenPostedIds.has(userId)) {
        return;
    }
    discoverySeenPostedIds.add(userId);
    try {
        await apiPost('/discovery/seen', { user_id: userId });
    } catch (err) {
        logDebug('error', 'discovery', 'markDiscoverySeen failed', {
            userId,
            error: err instanceof Error ? err.message : String(err),
        });
    }
}

/**
 * Mark the current deck as finished (contract 8.0.0 per-user cooldown).
 * Idempotent — safe to call when the end slide is shown.
 */
export async function markDiscoveryExhausted(): Promise<void> {
    const store = useStrangerStore.getState();
    if (store.discoveryExhausted || store.discoveryExhaustedMarking) {
        return;
    }
    store.setDiscoveryExhaustedMarking(true);
    try {
        const raw = await apiPost<Record<string, unknown>>('/discovery/exhausted');
        applyDiscoveryMetaFields({
            expires_at: raw.expires_at === null
                ? null
                : (typeof raw.expires_at === 'string' ? raw.expires_at : undefined),
            exhausted: raw.exhausted !== undefined ? Boolean(raw.exhausted) : true,
        });
        store.setDiscoveryExhausted(true);
    } catch (err) {
        logDebug('error', 'discovery', 'markDiscoveryExhausted failed', {
            error: err instanceof Error ? err.message : String(err),
        });
        // Soft-fail: still show end UI; next meta/list will reconcile.
    } finally {
        useStrangerStore.getState().setDiscoveryExhaustedMarking(false);
    }
}

/** Load the next discovery page (pagination is free — contract 5.26.0). */
export async function requestLoadMoreUsers(): Promise<void> {
    const store = useStrangerStore.getState();
    if (store.usersLoading || store.usersCurrentPage >= store.usersLastPage) {
        return;
    }

    await loadUsersPage(true);
}

async function appendDiscoveryPagesUntil(
    shouldContinue: (state: ReturnType<typeof useStrangerStore.getState>) => boolean,
): Promise<void> {
    let state = useStrangerStore.getState();
    while (shouldContinue(state) && state.usersCurrentPage < state.usersLastPage) {
        if (state.usersLoading) {
            return;
        }
        await loadUsersPage(true);
        state = useStrangerStore.getState();
    }
}

/**
 * Load discovery list pages needed to restore the saved card position after a cold start.
 * Without this, only page 1 reloads and a user seen on page 2+ (or the end CTA) would snap back.
 *
 * Active feed has `expires_at: null` (contract 8.0.0). Cooldown uses a concrete TTL after exhausted.
 */
export async function ensureDiscoveryListForResume(): Promise<void> {
    const store = useStrangerStore.getState();
    if (store.usersLoading) {
        return;
    }

    // Drop stale resume when a saved cooldown `expires_at` has already ended (wall clock).
    clearDiscoveryResumeIfPeriodEnded();

    try {
        await loadDiscoveryMeta();
    } catch {
        // Fall through to list fetch — meta failure should not block Discovery.
    }

    const afterMeta = useStrangerStore.getState();
    if (afterMeta.discoveryExhausted) {
        clearDiscoveryResumePosition();
        syncDiscoveryResumeExpiresAt(afterMeta.discoveryExpiresAt);
        return;
    }

    let resume = getDiscoveryResumeTarget();
    const memoryExpired = afterMeta.users.length > 0 && isDiscoveryPeriodExpired();
    const needNetworkReload = afterMeta.users.length === 0 || memoryExpired;

    if (needNetworkReload) {
        await loadUsersPage(false, { skipCache: true });
    }

    const afterLoad = useStrangerStore.getState();
    if (afterLoad.discoveryExhausted) {
        clearDiscoveryResumePosition();
        syncDiscoveryResumeExpiresAt(afterLoad.discoveryExpiresAt);
        return;
    }

    const currentExpiresAt = afterLoad.discoveryExpiresAt;

    // Cooldown TTL changed vs saved resume — start fresh.
    if (isDiscoveryResumePeriodStale(currentExpiresAt)) {
        clearDiscoveryResumePosition();
        syncDiscoveryResumeExpiresAt(currentExpiresAt);
        return;
    }

    syncDiscoveryResumeExpiresAt(currentExpiresAt);
    resume = getDiscoveryResumeTarget();
    if (!resume) {
        return;
    }

    if (resume.listExhausted) {
        // Rebuild the full rail so the end CTA can be restored.
        await appendDiscoveryPagesUntil(() => true);
        return;
    }

    if (resume.cardUserId) {
        await appendDiscoveryPagesUntil((state) => {
            const found = state.users.some((user) => user.user_id === resume.cardUserId);
            const targetPages = Math.max(1, resume.usersLoadedPages);
            return !found && state.usersCurrentPage < targetPages;
        });
        return;
    }

    if (resume.cardIndex > 0) {
        const targetPages = Math.max(1, resume.usersLoadedPages);
        await appendDiscoveryPagesUntil((state) => state.usersCurrentPage < targetPages);
    }
}

/**
 * Ms until per-user Discovery cooldown ends (contract 8.0.0).
 * Returns null when active feed (`expires_at` null) or already expired.
 */
export function msUntilDiscoveryPeriodEnds(): number | null {
    const expiresAt = useStrangerStore.getState().discoveryExpiresAt;
    if (!expiresAt) {
        return null;
    }
    const ends = new Date(expiresAt).getTime();
    if (!Number.isFinite(ends)) {
        return null;
    }
    const ms = ends - Date.now();
    return ms > 0 ? ms : null;
}
