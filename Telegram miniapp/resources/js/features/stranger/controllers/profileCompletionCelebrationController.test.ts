import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type { UserProfile } from '@/platform/api/types';

type StoreState = {
    cachedProfile: UserProfile | null;
    profileCompletionNudgeOpen: boolean;
    incompleteProfileOpen: boolean;
    profileCompleteCelebrationOpen: boolean;
    setProfileCompletionNudgeOpen: (open: boolean) => void;
    setIncompleteProfileOpen: (open: boolean) => void;
    setProfileCompleteCelebrationOpen: (open: boolean) => void;
};

let storeState: StoreState;

vi.mock('../state/strangerStore', () => ({
    useStrangerStore: {
        getState: () => storeState,
    },
}));

vi.mock('@/platform/lib/viewerId', () => ({
    getTelegramViewerId: () => null,
}));

import {
    __resetCelebrationForTests,
    hasShownProfileCompleteCelebration,
    maybeShowProfileCompleteCelebration,
} from '@/features/stranger/controllers/profileCompletionCelebrationController';

function stubLocalStorage(): void {
    const store = new Map<string, string>();
    vi.stubGlobal('localStorage', {
        getItem: (key: string) => store.get(key) ?? null,
        setItem: (key: string, value: string) => {
            store.set(key, value);
        },
        removeItem: (key: string) => {
            store.delete(key);
        },
        clear: () => {
            store.clear();
        },
    });
}

function v2CompleteProfile(): UserProfile {
    return {
        user_id: 42,
        display_name: 'سارا',
        bio: 'درباره من',
        height: 170,
        photos: [{
            id: 1,
            url: '/a.jpg',
            sort_order: 0,
            is_primary: true,
            face_detected: true,
            analysis_pending: false,
        }],
        own_tags: [
            { id: 1, name: 'a', category: 'Appearance' },
            { id: 2, name: 'b', category: 'Personality' },
            { id: 3, name: 'c', category: 'Habits' },
            { id: 4, name: 'd', category: 'Lifestyle' },
            { id: 5, name: 'e', category: 'Interests' },
            { id: 6, name: 'f', category: 'Values' },
        ],
        more_info: {
            job: 'مهندس',
            education: 'UndergraduateDegree',
            field_of_study: 'کامپیوتر',
            exercise: 'Frequently',
            drinking: 'Never',
            smoking: 'Never',
        },
    };
}

describe('profileCompletionCelebrationController', () => {
    beforeEach(() => {
        stubLocalStorage();
        storeState = {
            cachedProfile: v2CompleteProfile(),
            profileCompletionNudgeOpen: true,
            incompleteProfileOpen: true,
            profileCompleteCelebrationOpen: false,
            setProfileCompletionNudgeOpen: (open) => {
                storeState.profileCompletionNudgeOpen = open;
            },
            setIncompleteProfileOpen: (open) => {
                storeState.incompleteProfileOpen = open;
            },
            setProfileCompleteCelebrationOpen: (open) => {
                storeState.profileCompleteCelebrationOpen = open;
            },
        };
        __resetCelebrationForTests(42);
    });

    afterEach(() => {
        vi.unstubAllGlobals();
        vi.restoreAllMocks();
    });

    it('opens once on incomplete → complete when v2 checklist is met', () => {
        expect(maybeShowProfileCompleteCelebration(false, true)).toBe(true);
        expect(storeState.profileCompleteCelebrationOpen).toBe(true);
        expect(storeState.profileCompletionNudgeOpen).toBe(false);
        expect(storeState.incompleteProfileOpen).toBe(false);
        expect(hasShownProfileCompleteCelebration(42)).toBe(true);
    });

    it('does not celebrate when Core says complete but local v2 is incomplete', () => {
        storeState.cachedProfile = {
            user_id: 42,
            bio: 'بیو',
            height: 170,
            photos: [{
                id: 1,
                url: '/a.jpg',
                sort_order: 0,
                is_primary: true,
                face_detected: true,
                analysis_pending: false,
            }],
            own_tags: [{ id: 1, name: 'خنده‌رو', category: 'Personality' }],
            more_info: {
                job: null,
                education: null,
                field_of_study: null,
                exercise: null,
                drinking: null,
                smoking: null,
            },
        };
        expect(maybeShowProfileCompleteCelebration(false, true)).toBe(false);
        expect(storeState.profileCompleteCelebrationOpen).toBe(false);
    });

    it('never repeats after first show', () => {
        expect(maybeShowProfileCompleteCelebration(false, true)).toBe(true);
        storeState.profileCompleteCelebrationOpen = false;
        expect(maybeShowProfileCompleteCelebration(false, true)).toBe(false);
        expect(storeState.profileCompleteCelebrationOpen).toBe(false);
    });

    it('skips when already complete or still incomplete', () => {
        expect(maybeShowProfileCompleteCelebration(true, true)).toBe(false);
        expect(maybeShowProfileCompleteCelebration(false, false)).toBe(false);
        expect(storeState.profileCompleteCelebrationOpen).toBe(false);
    });
});
