import { beforeEach, describe, expect, it, vi } from 'vitest';
import type { UserProfile } from '@/platform/api/types';

let storeState: {
    primaryFaceReady: boolean;
    primaryFaceRequiredOpen: boolean;
    cachedProfile: UserProfile | null;
    setPrimaryFaceRequiredOpen: ReturnType<typeof vi.fn>;
    setPrimaryFaceReady: ReturnType<typeof vi.fn>;
    applyBootstrap: ReturnType<typeof vi.fn>;
};

vi.mock('../state/strangerStore', () => ({
    useStrangerStore: {
        getState: () => storeState,
        setState: (partial: Partial<typeof storeState>) => {
            storeState = { ...storeState, ...partial };
        },
    },
}));

vi.mock('../controllers/editProfileController', () => ({
    openEditProfile: vi.fn(async () => undefined),
}));

import {
    closePrimaryFaceRequiredModal,
    requirePrimaryFaceReady,
} from './primaryFace';
import { maybeShowPrimaryFaceRequiredModal } from '../controllers/primaryFaceController';

function profile(overrides: Partial<UserProfile> = {}): UserProfile {
    return {
        user_id: 1,
        display_name: 'Ali',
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
        onboarding_completed: true,
        ...overrides,
    };
}

describe('primary-face entry + action gates', () => {
    beforeEach(() => {
        storeState = {
            primaryFaceReady: false,
            primaryFaceRequiredOpen: false,
            cachedProfile: profile(),
            setPrimaryFaceRequiredOpen: vi.fn((open: boolean) => {
                storeState.primaryFaceRequiredOpen = open;
            }),
            setPrimaryFaceReady: vi.fn((value: boolean) => {
                storeState.primaryFaceReady = value;
            }),
            applyBootstrap: vi.fn(),
        };
    });

    it('requirePrimaryFaceReady opens the modal when not ready', () => {
        expect(requirePrimaryFaceReady()).toBe(false);
        expect(storeState.setPrimaryFaceRequiredOpen).toHaveBeenCalledWith(true);
    });

    it('requirePrimaryFaceReady allows the action when ready', () => {
        storeState.primaryFaceReady = true;
        expect(requirePrimaryFaceReady()).toBe(true);
        expect(storeState.setPrimaryFaceRequiredOpen).not.toHaveBeenCalled();
    });

    it('shows the entry modal after onboarding when not ready', () => {
        maybeShowPrimaryFaceRequiredModal();
        expect(storeState.setPrimaryFaceRequiredOpen).toHaveBeenCalledWith(true);
    });

    it('skips the entry modal when startParam is edit', () => {
        maybeShowPrimaryFaceRequiredModal({ skipIfEdit: true });
        expect(storeState.setPrimaryFaceRequiredOpen).not.toHaveBeenCalled();
    });

    it('skips the entry modal while onboarding is incomplete', () => {
        storeState.cachedProfile = profile({ onboarding_completed: false });
        maybeShowPrimaryFaceRequiredModal();
        expect(storeState.setPrimaryFaceRequiredOpen).not.toHaveBeenCalled();
    });

    it('closePrimaryFaceRequiredModal dismisses the overlay', () => {
        requirePrimaryFaceReady();
        closePrimaryFaceRequiredModal();
        expect(storeState.setPrimaryFaceRequiredOpen).toHaveBeenLastCalledWith(false);
    });
});
