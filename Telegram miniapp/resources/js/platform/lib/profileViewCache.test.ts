import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import {
    clearProfileViewCache,
    dedupeProfileFetch,
    getProfileViewCache,
    invalidateOwnProfileView,
    isProfileViewCacheFresh,
    putProfileViewCache,
    removeProfileViewCache,
    PROFILE_VIEW_CACHE_TTL_MS,
} from '@/platform/lib/profileViewCache';
import type { UserProfile } from '@/platform/api/types';

function sampleProfile(userId: number): UserProfile {
    return {
        user_id: userId,
        display_name: `User ${userId}`,
        gender: 'male',
        gender_label: 'مرد',
        has_gender_selected: true,
        avatar_url: null,
        has_custom_avatar: false,
        age: 25,
        province: null,
        city: null,
        is_verified: false,
        bio: null,
        photos: [],
        is_complete: true,
    };
}

describe('profileViewCache', () => {
    beforeEach(() => {
        clearProfileViewCache();
        vi.useFakeTimers();
    });

    afterEach(() => {
        vi.useRealTimers();
    });

    it('returns null for missing cache entries', () => {
        expect(getProfileViewCache(42)).toBeNull();
    });

    it('stores and retrieves profiles by user id', () => {
        const profile = sampleProfile(7);
        putProfileViewCache(7, profile);
        expect(getProfileViewCache(7)).toEqual(profile);
    });

    it('removes a single profile without clearing others', () => {
        putProfileViewCache(1, sampleProfile(1));
        putProfileViewCache(2, sampleProfile(2));

        removeProfileViewCache(1);

        expect(getProfileViewCache(1)).toBeNull();
        expect(getProfileViewCache(2)).toEqual(sampleProfile(2));
    });

    it('invalidateOwnProfileView drops cache and lets a new own fetch start', async () => {
        putProfileViewCache(5, sampleProfile(5));
        const staleFactory = vi.fn(async () => sampleProfile(5));
        const staleInflight = dedupeProfileFetch('own', staleFactory);

        invalidateOwnProfileView(5);

        expect(getProfileViewCache(5)).toBeNull();

        const freshFactory = vi.fn(async () => ({
            ...sampleProfile(5),
            display_name: 'Fresh',
        }));
        const fresh = dedupeProfileFetch('own', freshFactory);

        expect(fresh).not.toBe(staleInflight);
        await expect(fresh).resolves.toEqual(expect.objectContaining({ display_name: 'Fresh' }));
        expect(freshFactory).toHaveBeenCalledTimes(1);
        await staleInflight;
    });

    it('reports freshness within TTL and stale after TTL', () => {
        putProfileViewCache(3, sampleProfile(3));
        expect(isProfileViewCacheFresh(3)).toBe(true);

        vi.advanceTimersByTime(PROFILE_VIEW_CACHE_TTL_MS + 1);
        expect(isProfileViewCacheFresh(3)).toBe(false);
        expect(getProfileViewCache(3)).toEqual(sampleProfile(3));
    });

    it('clears cache and in-flight dedupe state', async () => {
        let resolveFetch: (value: UserProfile) => void = () => {};
        const fetchPromise = new Promise<UserProfile>((resolve) => {
            resolveFetch = resolve;
        });

        const deduped = dedupeProfileFetch(9, () => fetchPromise);
        clearProfileViewCache();

        expect(getProfileViewCache(9)).toBeNull();
        resolveFetch(sampleProfile(9));
        await expect(deduped).resolves.toEqual(sampleProfile(9));
    });

    it('dedupes concurrent fetches for the same user id', async () => {
        const factory = vi.fn(async () => sampleProfile(11));

        const first = dedupeProfileFetch(11, factory);
        const second = dedupeProfileFetch(11, factory);

        expect(first).toBe(second);
        await first;
        expect(factory).toHaveBeenCalledTimes(1);
    });
});
