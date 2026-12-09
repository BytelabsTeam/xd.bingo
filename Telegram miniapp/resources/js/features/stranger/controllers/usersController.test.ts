import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const { apiGet, apiPost, getTelegramViewerId, putListCache, getDiscoveryResumeTarget, clearDiscoveryResumeIfPeriodEnded, clearDiscoveryResumePosition, isDiscoveryResumePeriodStale, syncDiscoveryResumeExpiresAt, storeState } = vi.hoisted(() => {
    const storeState = {
        users: [] as Array<{ user_id: number }>,
        usersLoading: false,
        usersCurrentPage: 0,
        usersLastPage: 1,
        discoveryExpiresAt: null as string | null,
        discoveryExhausted: false,
        discoveryFilters: null as unknown,
        discoveryExhaustedMarking: false,
        setUsersLoading: vi.fn(),
        setUsersRefreshing: vi.fn(),
        setUsers: vi.fn((users: Array<{ user_id: number }>, append = false) => {
            storeState.users = append ? [...storeState.users, ...users] : [...users];
        }),
        setLikeStatus: vi.fn(),
        setUsersPagination: vi.fn((current: number, last: number) => {
            storeState.usersCurrentPage = current;
            storeState.usersLastPage = last;
        }),
        setDiscoveryExpiresAt: vi.fn((expiresAt: string | null) => {
            storeState.discoveryExpiresAt = expiresAt;
        }),
        setDiscoveryExhausted: vi.fn((exhausted: boolean) => {
            storeState.discoveryExhausted = exhausted;
        }),
        setDiscoveryFilters: vi.fn((filters: unknown) => {
            storeState.discoveryFilters = filters;
        }),
        setDiscoveryExhaustedMarking: vi.fn((marking: boolean) => {
            storeState.discoveryExhaustedMarking = marking;
        }),
        showToast: vi.fn(),
    };

    return {
        apiGet: vi.fn(),
        apiPost: vi.fn(),
        getTelegramViewerId: vi.fn(() => 'viewer-1'),
        putListCache: vi.fn(async () => undefined),
        getDiscoveryResumeTarget: vi.fn(),
        clearDiscoveryResumeIfPeriodEnded: vi.fn(() => false),
        clearDiscoveryResumePosition: vi.fn(),
        isDiscoveryResumePeriodStale: vi.fn(() => false),
        syncDiscoveryResumeExpiresAt: vi.fn(),
        storeState,
    };
});

vi.mock('@/platform/api/client', () => ({
    apiGet: (...args: unknown[]) => apiGet(...args),
    apiPost: (...args: unknown[]) => apiPost(...args),
    apiPut: vi.fn(),
}));

vi.mock('@/platform/lib/viewerId', () => ({
    getTelegramViewerId: () => getTelegramViewerId(),
}));

vi.mock('@/platform/lib/listCache', async () => {
    const actual = await vi.importActual<typeof import('@/platform/lib/listCache')>(
        '@/platform/lib/listCache',
    );
    return {
        ...actual,
        putListCache: (...args: unknown[]) => putListCache(...args),
    };
});

vi.mock('../helpers/gridDiscoveryScroll', () => ({
    getDiscoveryResumeTarget: () => getDiscoveryResumeTarget(),
    clearDiscoveryResumeIfPeriodEnded: () => clearDiscoveryResumeIfPeriodEnded(),
    clearDiscoveryResumePosition: () => clearDiscoveryResumePosition(),
    isDiscoveryResumePeriodStale: (expires: string | null) => isDiscoveryResumePeriodStale(expires),
    syncDiscoveryResumeExpiresAt: (expires: string | null) => syncDiscoveryResumeExpiresAt(expires),
}));

vi.mock('../state/strangerStore', () => ({
    useStrangerStore: {
        getState: () => storeState,
    },
}));

vi.mock('@/platform/debug/debugLog', () => ({
    logDebug: vi.fn(),
}));

import {
    ensureDiscoveryListForResume,
    isDiscoveryPeriodExpired,
    markDiscoverySeen,
    resetDiscoverySeenIdsForTests,
} from './usersController';

function pagePayload(
    page: number,
    hasMore: boolean,
    ids: number[],
    expiresAt: string | null,
) {
    return {
        items: ids.map((id) => ({ id, display_name: `u${id}` })),
        page,
        page_size: ids.length,
        has_more: hasMore,
        period_id: 'period-a',
        expires_at: expiresAt,
        exhausted: false,
        filters: null,
    };
}

function metaPayload(expiresAt: string | null, exhausted = false) {
    return {
        period_id: 'period-a',
        expires_at: expiresAt,
        refresh_in_seconds: expiresAt ? 7200 : 0,
        page_size: 50,
        next_page_coins: 0,
        max_unlocked_page: exhausted ? 0 : 1,
        ranking_profile_name: null,
        exhausted,
        filters: null,
    };
}

describe('ensureDiscoveryListForResume', () => {
    beforeEach(() => {
        storeState.users = [];
        storeState.usersLoading = false;
        storeState.usersCurrentPage = 0;
        storeState.usersLastPage = 1;
        storeState.discoveryExpiresAt = null;
        storeState.discoveryExhausted = false;
        storeState.discoveryFilters = null;
        storeState.discoveryExhaustedMarking = false;
        apiGet.mockReset();
        apiPost.mockReset();
        putListCache.mockClear();
        getDiscoveryResumeTarget.mockReset();
        clearDiscoveryResumeIfPeriodEnded.mockReset();
        clearDiscoveryResumeIfPeriodEnded.mockReturnValue(false);
        clearDiscoveryResumePosition.mockClear();
        isDiscoveryResumePeriodStale.mockReset();
        isDiscoveryResumePeriodStale.mockReturnValue(false);
        syncDiscoveryResumeExpiresAt.mockClear();
        resetDiscoverySeenIdsForTests();
    });

    afterEach(() => {
        vi.clearAllMocks();
    });

    it('reloads all pages and keeps exhausted resume for active frozen feed', async () => {
        getDiscoveryResumeTarget
            .mockReturnValueOnce({
                gridScrollTop: 0,
                cardIndex: 4,
                cardUserId: null,
                usersLoadedPages: 2,
                discoveryExpiresAt: null,
                listExhausted: true,
            })
            .mockReturnValueOnce({
                gridScrollTop: 0,
                cardIndex: 4,
                cardUserId: null,
                usersLoadedPages: 2,
                discoveryExpiresAt: null,
                listExhausted: true,
            });

        apiGet
            .mockResolvedValueOnce(metaPayload(null))
            .mockResolvedValueOnce(pagePayload(1, true, [1, 2], null))
            .mockResolvedValueOnce(pagePayload(2, false, [3, 4], null));

        await ensureDiscoveryListForResume();

        expect(apiGet).toHaveBeenCalledTimes(3);
        expect(apiGet).toHaveBeenNthCalledWith(1, '/discovery/meta');
        expect(apiGet).toHaveBeenNthCalledWith(2, '/discovery/list?page=1');
        expect(apiGet).toHaveBeenNthCalledWith(3, '/discovery/list?page=2');
        expect(storeState.users.map((u) => u.user_id)).toEqual([1, 2, 3, 4]);
        expect(storeState.discoveryExpiresAt).toBeNull();
        expect(putListCache).not.toHaveBeenCalled();
        expect(clearDiscoveryResumePosition).not.toHaveBeenCalled();
        expect(syncDiscoveryResumeExpiresAt).toHaveBeenCalledWith(null);
    });

    it('does not treat in-memory active feed (expires_at null) as expired', async () => {
        storeState.users = [{ user_id: 1 }, { user_id: 2 }];
        storeState.usersCurrentPage = 1;
        storeState.usersLastPage = 1;
        storeState.discoveryExpiresAt = null;
        getDiscoveryResumeTarget.mockReturnValue(null);

        apiGet.mockResolvedValueOnce(metaPayload(null));

        await ensureDiscoveryListForResume();

        expect(isDiscoveryPeriodExpired()).toBe(false);
        expect(apiGet).toHaveBeenCalledTimes(1);
        expect(apiGet).toHaveBeenCalledWith('/discovery/meta');
        expect(storeState.users.map((u) => u.user_id)).toEqual([1, 2]);
    });

    it('clears resume when Core cooldown expires_at rotates', async () => {
        getDiscoveryResumeTarget.mockReturnValue({
            gridScrollTop: 0,
            cardIndex: 4,
            cardUserId: null,
            usersLoadedPages: 2,
            discoveryExpiresAt: '2099-01-01T00:30:00Z',
            listExhausted: true,
        });
        isDiscoveryResumePeriodStale.mockReturnValue(true);
        apiGet
            .mockResolvedValueOnce(metaPayload('2099-01-01T01:00:00Z'))
            .mockResolvedValueOnce(
                pagePayload(1, false, [10, 20], '2099-01-01T01:00:00Z'),
            );

        await ensureDiscoveryListForResume();

        expect(clearDiscoveryResumePosition).toHaveBeenCalled();
        expect(apiGet).toHaveBeenCalledTimes(2);
        expect(storeState.users.map((u) => u.user_id)).toEqual([10, 20]);
    });

    it('loads pages until the saved card user is found', async () => {
        getDiscoveryResumeTarget
            .mockReturnValueOnce({
                gridScrollTop: 0,
                cardIndex: 3,
                cardUserId: 4,
                usersLoadedPages: 2,
                discoveryExpiresAt: null,
                listExhausted: false,
            })
            .mockReturnValueOnce({
                gridScrollTop: 0,
                cardIndex: 3,
                cardUserId: 4,
                usersLoadedPages: 2,
                discoveryExpiresAt: null,
                listExhausted: false,
            });

        apiGet
            .mockResolvedValueOnce(metaPayload(null))
            .mockResolvedValueOnce(pagePayload(1, true, [1, 2], null))
            .mockResolvedValueOnce(pagePayload(2, false, [3, 4], null));

        await ensureDiscoveryListForResume();

        expect(apiGet).toHaveBeenCalledTimes(3);
        expect(storeState.users.map((u) => u.user_id)).toEqual([1, 2, 3, 4]);
    });

    it('skips list fetch when meta reports per-user exhausted cooldown', async () => {
        const expiresAt = '2099-01-01T00:30:00Z';
        apiGet.mockResolvedValueOnce(metaPayload(expiresAt, true));

        await ensureDiscoveryListForResume();

        expect(apiGet).toHaveBeenCalledTimes(1);
        expect(apiGet).toHaveBeenCalledWith('/discovery/meta');
        expect(storeState.discoveryExhausted).toBe(true);
        expect(storeState.discoveryExpiresAt).toBe(expiresAt);
        expect(storeState.users).toEqual([]);
        expect(clearDiscoveryResumePosition).toHaveBeenCalled();
    });
});

describe('markDiscoverySeen', () => {
    beforeEach(() => {
        apiPost.mockReset();
        resetDiscoverySeenIdsForTests();
    });

    it('posts user_id once and dedupes subsequent calls', async () => {
        apiPost.mockResolvedValue({ seen: true, user_id: 42 });

        await markDiscoverySeen(42);
        await markDiscoverySeen(42);

        expect(apiPost).toHaveBeenCalledTimes(1);
        expect(apiPost).toHaveBeenCalledWith('/discovery/seen', { user_id: 42 });
    });

    it('ignores invalid ids', async () => {
        await markDiscoverySeen(0);
        await markDiscoverySeen(-1);
        expect(apiPost).not.toHaveBeenCalled();
    });

    it('soft-fails without throwing', async () => {
        apiPost.mockRejectedValue(new Error('422 discovery.cannot_seen_self'));
        await expect(markDiscoverySeen(7)).resolves.toBeUndefined();
        expect(apiPost).toHaveBeenCalledTimes(1);
    });
});
