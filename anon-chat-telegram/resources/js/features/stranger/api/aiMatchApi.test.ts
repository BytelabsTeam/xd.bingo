import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import {
    canOpenAiMatchWithoutUnlock,
    clearPrehydratedAiMatchList,
    fetchAiMatchListUntilReady,
    fetchAiMatchMeta,
    getPrehydratedAiMatchList,
    hasAiMatchUnlockChanges,
    isAiMatchPhotoLocked,
    rememberAiMatchList,
    reconcileAiMatchList,
    resolveUnlockBalance,
} from '@/features/stranger/api/aiMatchApi';
import { apiGet, apiRequestWithStatus } from '@/platform/api/client';
import { waitForAiMatchListUpdated } from '@/features/chat/realtime/fetch';

vi.mock('@/platform/api/client', () => ({
    apiRequestWithStatus: vi.fn(),
    apiGet: vi.fn(),
}));

vi.mock('@/features/chat/realtime/fetch', () => ({
    waitForAiMatchListUpdated: vi.fn(),
}));

const mockedRequest = vi.mocked(apiRequestWithStatus);
const mockedGet = vi.mocked(apiGet);
const mockedWaitList = vi.mocked(waitForAiMatchListUpdated);

const baseList = {
    period_id: '2026-07-14',
    expires_at: '2026-07-15T00:00:00+03:30',
    unlock_profile_coins: 10,
    items: [
        {
            id: 1,
            display_name: 'Sara',
            gender: 'female',
            age: 24,
            province: 'Tehran',
            city: 'Tehran',
            bio: null,
            verification_status: 'None',
            own_tags: [],
            ai_match: { rank: 2, match_score: 70, photo_visible: false, unlocked: false },
        },
    ],
};

describe('AI Match free-slot helpers (2.17.2)', () => {
    it('locks when neither photo_visible nor unlocked', () => {
        expect(isAiMatchPhotoLocked({ rank: 2, match_score: 50, photo_visible: false, unlocked: false })).toBe(true);
        expect(canOpenAiMatchWithoutUnlock({ rank: 2, match_score: 50, photo_visible: false, unlocked: false })).toBe(false);
    });

    it('allows open without unlock when photo_visible (first-period rank #1)', () => {
        expect(isAiMatchPhotoLocked({ rank: 1, match_score: 80, photo_visible: true, unlocked: false })).toBe(false);
        expect(canOpenAiMatchWithoutUnlock({ rank: 1, match_score: 80, photo_visible: true, unlocked: false })).toBe(true);
    });

    it('allows open when unlocked even if photo_visible is false', () => {
        expect(isAiMatchPhotoLocked({ rank: 3, match_score: 40, photo_visible: false, unlocked: true })).toBe(false);
        expect(canOpenAiMatchWithoutUnlock({ rank: 3, match_score: 40, photo_visible: false, unlocked: true })).toBe(true);
    });
});

describe('reconcileAiMatchList', () => {
    it('returns fresh list as source of truth', () => {
        const fresh = {
            ...baseList,
            items: [
                {
                    ...baseList.items[0],
                    ai_match: { rank: 2, match_score: 70, photo_visible: false, unlocked: true },
                },
            ],
        };

        expect(reconcileAiMatchList(baseList, fresh)).toEqual(fresh);
    });
});

describe('hasAiMatchUnlockChanges', () => {
    it('detects locked to unlocked transition', () => {
        const fresh = {
            ...baseList,
            items: [
                {
                    ...baseList.items[0],
                    ai_match: { rank: 2, match_score: 70, photo_visible: false, unlocked: true },
                },
            ],
        };

        expect(hasAiMatchUnlockChanges(baseList, fresh)).toBe(true);
    });

    it('returns false when unlock state unchanged', () => {
        expect(hasAiMatchUnlockChanges(baseList, baseList)).toBe(false);
    });

    it('returns false when period_id differs', () => {
        const fresh = { ...baseList, period_id: '2026-07-15' };
        expect(hasAiMatchUnlockChanges(baseList, fresh)).toBe(false);
    });
});

describe('resolveUnlockBalance', () => {
    it('prefers balance from Core 2.19 unlock response', () => {
        expect(resolveUnlockBalance({ profile: baseList.items[0], balance: 42 })).toBe(42);
    });

    it('falls back to coin_balance alias', () => {
        expect(resolveUnlockBalance({ profile: baseList.items[0], coin_balance: 7 })).toBe(7);
    });
});

describe('prehydrated AI Match list', () => {
    afterEach(() => {
        clearPrehydratedAiMatchList();
    });

    it('returns remembered list while expires_at is in the future', () => {
        const future = new Date(Date.now() + 60_000).toISOString();
        rememberAiMatchList({ ...baseList, expires_at: future });
        expect(getPrehydratedAiMatchList()?.period_id).toBe(baseList.period_id);
    });

    it('returns null when remembered list is expired', () => {
        rememberAiMatchList({ ...baseList, expires_at: '2000-01-01T00:00:00Z' });
        expect(getPrehydratedAiMatchList()).toBeNull();
    });

    it('keeps unlock patches in memory via rememberAiMatchList', () => {
        const future = new Date(Date.now() + 60_000).toISOString();
        rememberAiMatchList({ ...baseList, expires_at: future });
        const unlocked = {
            ...baseList,
            expires_at: future,
            items: [
                {
                    ...baseList.items[0],
                    ai_match: { rank: 2, match_score: 70, photo_visible: false, unlocked: true },
                },
            ],
        };
        rememberAiMatchList(unlocked);
        expect(getPrehydratedAiMatchList()?.items[0].ai_match.unlocked).toBe(true);
    });
});

describe('fetchAiMatchMeta', () => {
    beforeEach(() => {
        mockedGet.mockReset();
    });

    it('GETs /meta under the AI Match API base', async () => {
        mockedGet.mockResolvedValueOnce({
            period_id: '2026-07-14',
            expires_at: '2026-07-15T00:00:00+03:30',
            unlock_profile_coins: 12,
        });

        await expect(fetchAiMatchMeta()).resolves.toMatchObject({
            unlock_profile_coins: 12,
        });
        expect(mockedGet).toHaveBeenCalledWith('/meta', expect.stringContaining('/ai-match'));
    });
});

describe('fetchAiMatchListUntilReady', () => {
    beforeEach(() => {
        mockedRequest.mockReset();
        mockedWaitList.mockReset();
    });

    it('waits for AiMatchListUpdated after 202 generating', async () => {
        const list = {
            period_id: '2026-07-13',
            expires_at: '2026-07-14T00:00:00+03:30',
            unlock_profile_coins: 10,
            first_period_free: false,
            items: [],
        };

        mockedRequest.mockResolvedValueOnce({
            status: 202,
            data: {
                period_id: '2026-07-13',
                expires_at: '2026-07-14T00:00:00+03:30',
                status: 'generating',
                poll_after_ms: 500,
            },
        });
        mockedWaitList.mockResolvedValueOnce(list);

        const onGenerating = vi.fn();
        await expect(fetchAiMatchListUntilReady(onGenerating)).resolves.toMatchObject({
            period_id: '2026-07-13',
            items: [],
        });
        expect(mockedRequest).toHaveBeenCalledTimes(1);
        expect(mockedWaitList).toHaveBeenCalledTimes(1);
        expect(onGenerating).toHaveBeenCalledTimes(1);
    });

    it('returns immediately on 200', async () => {
        mockedRequest.mockResolvedValueOnce({
            status: 200,
            data: {
                period_id: '2026-07-13',
                expires_at: '2026-07-14T00:00:00+03:30',
                unlock_profile_coins: 10,
                items: [{ id: 7 }],
            },
        });

        await expect(fetchAiMatchListUntilReady()).resolves.toMatchObject({
            items: [{ id: 7 }],
        });
        expect(mockedRequest).toHaveBeenCalledTimes(1);
        expect(mockedWaitList).not.toHaveBeenCalled();
    });
});
