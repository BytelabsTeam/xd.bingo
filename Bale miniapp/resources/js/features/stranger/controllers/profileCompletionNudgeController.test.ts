import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

type StoreState = {
    profileComplete: boolean;
    profileCompletionNudgeOpen: boolean;
    genderModalOpen: boolean;
    incompleteProfileOpen: boolean;
    currentScreen: string;
    cachedProfile: { user_id: number; display_name: string } | null;
    setProfileCompletionNudgeOpen: (open: boolean) => void;
};

let storeState: StoreState;

vi.mock('../state/strangerStore', () => ({
    useStrangerStore: {
        getState: () => storeState,
    },
}));

vi.mock('./editProfileController', () => ({
    openEditProfile: vi.fn(),
}));

vi.mock('@/platform/lib/viewerId', () => ({
    getTelegramViewerId: () => null,
}));

import {
    NUDGE_MAX_SHOWS,
    __resetNudgeCountForTests,
    getProfileCompletionNudgeCount,
    incrementProfileCompletionNudgeCount,
    maybeShowProfileCompletionNudge,
} from '@/features/stranger/controllers/profileCompletionNudgeController';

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

describe('profileCompletionNudgeController', () => {
    beforeEach(() => {
        stubLocalStorage();
        storeState = {
            profileComplete: false,
            profileCompletionNudgeOpen: false,
            genderModalOpen: false,
            incompleteProfileOpen: false,
            currentScreen: 'users',
            cachedProfile: { user_id: 42, display_name: 'سارا' },
            setProfileCompletionNudgeOpen: (open) => {
                storeState.profileCompletionNudgeOpen = open;
            },
        };
        __resetNudgeCountForTests(42);
    });

    afterEach(() => {
        vi.unstubAllGlobals();
        vi.restoreAllMocks();
    });

    it('increments and caps at 3 shows', () => {
        expect(getProfileCompletionNudgeCount(42)).toBe(0);
        expect(incrementProfileCompletionNudgeCount(42)).toBe(1);
        expect(incrementProfileCompletionNudgeCount(42)).toBe(2);
        expect(incrementProfileCompletionNudgeCount(42)).toBe(3);
        expect(incrementProfileCompletionNudgeCount(42)).toBe(3);
        expect(getProfileCompletionNudgeCount(42)).toBe(NUDGE_MAX_SHOWS);
    });

    it('opens nudge when profile incomplete and under cap', () => {
        maybeShowProfileCompletionNudge();
        expect(storeState.profileCompletionNudgeOpen).toBe(true);
        expect(getProfileCompletionNudgeCount(42)).toBe(1);
    });

    it('does not open when already complete', () => {
        storeState.profileComplete = true;
        maybeShowProfileCompletionNudge();
        expect(storeState.profileCompletionNudgeOpen).toBe(false);
        expect(getProfileCompletionNudgeCount(42)).toBe(0);
    });

    it('stops after 3 shows', () => {
        for (let i = 0; i < 3; i += 1) {
            storeState.profileCompletionNudgeOpen = false;
            maybeShowProfileCompletionNudge();
        }
        expect(getProfileCompletionNudgeCount(42)).toBe(3);
        storeState.profileCompletionNudgeOpen = false;
        maybeShowProfileCompletionNudge();
        expect(storeState.profileCompletionNudgeOpen).toBe(false);
    });

    it('skips while gender modal is open', () => {
        storeState.genderModalOpen = true;
        maybeShowProfileCompletionNudge();
        expect(storeState.profileCompletionNudgeOpen).toBe(false);
        expect(getProfileCompletionNudgeCount(42)).toBe(0);
    });
});
