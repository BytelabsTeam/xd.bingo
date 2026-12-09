import { beforeEach, describe, expect, it, vi } from 'vitest';

type EditForm = {
    display_name: string;
    bio: string;
    birth_year: number;
    birth_month: number;
    birth_day: number;
    height: string;
    gender: string;
    looking_for: string;
    province: string;
    city: string;
    own_tag_ids: number[];
    own_tags_preview: Array<{ id: number; name: string; category?: string }>;
    ownTagsDirty: boolean;
    avatarPreview: string;
};

type StoreState = {
    profileComplete: boolean;
    cachedProfile: { is_verified?: boolean; more_info?: Record<string, string | null> | null } | null;
    editForm: EditForm;
    editPhotos: Array<{ id: string }>;
};

let storeState: StoreState;

vi.mock('../state/strangerStore', () => ({
    useStrangerStore: {
        getState: () => storeState,
    },
}));

vi.mock('@/platform/api/client', () => ({
    apiGet: vi.fn(),
    apiPut: vi.fn(),
}));

vi.mock('./navigationController', () => ({
    showScreen: vi.fn(),
}));

vi.mock('./profileController', () => ({
    fetchOwnProfile: vi.fn(),
}));

vi.mock('./usersController', () => ({
    loadUsersPage: vi.fn(),
}));

vi.mock('./profilePhotoController', () => ({
    deleteProfilePhoto: vi.fn(),
    fetchProfilePhotos: vi.fn(),
    reorderProfilePhotos: vi.fn(),
    setProfilePrimaryPhoto: vi.fn(),
    uploadProfilePhotos: vi.fn(),
}));

vi.mock('../helpers', () => ({
    getBirthDateInput: () => null,
    getDefaultAvatarUrl: () => '',
}));

import {
    getCompletionChecklist,
    isCompletionFormReady,
} from '@/features/stranger/controllers/editProfileController';

function blankForm(overrides: Partial<EditForm> = {}): EditForm {
    return {
        display_name: '',
        bio: '',
        birth_year: 0,
        birth_month: 0,
        birth_day: 0,
        height: '',
        gender: '',
        looking_for: '',
        province: '',
        city: '',
        own_tag_ids: [],
        own_tags_preview: [],
        ownTagsDirty: false,
        avatarPreview: '',
        ...overrides,
    };
}

function completeUnverifiedForm(overrides: Partial<EditForm> = {}): EditForm {
    return blankForm({
        display_name: 'سارا',
        bio: 'درباره من',
        birth_year: 1375,
        birth_month: 5,
        birth_day: 12,
        height: '165',
        gender: 'female',
        looking_for: 'Marriage',
        province: 'tehran',
        city: 'tehran',
        own_tag_ids: [1],
        own_tags_preview: [{ id: 1, name: 'خنده‌رو', category: 'Personality' }],
        ownTagsDirty: true,
        ...overrides,
    });
}

const BASE_IDS = [
    'photos',
    'display_name',
    'bio',
    'looking_for',
    'height',
] as const;

const DEMOGRAPHY_IDS = ['birth_date', 'location'] as const;

const TAG_CATEGORY_IDS = [
    'own_tags_Appearance',
    'own_tags_Personality',
    'own_tags_Habits',
    'own_tags_Lifestyle',
    'own_tags_Interests',
    'own_tags_Values',
] as const;

const MORE_INFO_IDS = [
    'more_job',
    'more_education',
    'more_field_of_study',
    'more_exercise',
    'more_drinking',
    'more_smoking',
] as const;

describe('editProfileController completion checklist', () => {
    beforeEach(() => {
        storeState = {
            profileComplete: false,
            cachedProfile: { is_verified: false, more_info: null },
            editForm: blankForm(),
            editPhotos: [],
        };
    });

    it('still requires looking_for when Core profile_complete is true', () => {
        storeState.profileComplete = true;
        storeState.editForm = blankForm();
        const lookingFor = getCompletionChecklist().find((item) => item.id === 'looking_for');
        expect(lookingFor?.done).toBe(false);
        expect(isCompletionFormReady()).toBe(false);
    });

    it('lists base + demography + tag categories + more_info on a blank unverified form', () => {
        const ids = getCompletionChecklist().map((item) => item.id);
        expect(ids).toEqual([
            ...BASE_IDS,
            ...DEMOGRAPHY_IDS,
            ...TAG_CATEGORY_IDS,
            ...MORE_INFO_IDS,
        ]);
        expect(getCompletionChecklist().every((item) => !item.done)).toBe(true);
        expect(isCompletionFormReady()).toBe(false);
    });

    it('omits birth and location for verified users', () => {
        storeState.cachedProfile = { is_verified: true, more_info: null };
        const ids = getCompletionChecklist().map((item) => item.id);
        expect(ids).toEqual([
            ...BASE_IDS,
            ...TAG_CATEGORY_IDS,
            ...MORE_INFO_IDS,
        ]);
        expect(isCompletionFormReady()).toBe(false);
    });

    it('marks filled fields done and keeps readiness false until required slots are done', () => {
        storeState.editForm = blankForm({
            display_name: 'سارا',
            bio: 'درباره من',
            height: '165',
            looking_for: 'Marriage',
        });
        storeState.editPhotos = [{ id: 'p1' }];

        const byId = Object.fromEntries(
            getCompletionChecklist().map((item) => [item.id, item.done]),
        );

        expect(byId.photos).toBe(true);
        expect(byId.display_name).toBe(true);
        expect(byId.bio).toBe(true);
        expect(byId.looking_for).toBe(true);
        expect(byId.height).toBe(true);
        expect(byId.birth_date).toBe(false);
        expect(byId.location).toBe(false);
        expect(byId.own_tags_Personality).toBe(false);
        expect(isCompletionFormReady()).toBe(false);
    });

    it('treats location as one checklist item requiring province and city', () => {
        storeState.editForm = completeUnverifiedForm();
        storeState.editForm.city = '';
        storeState.editPhotos = [{ id: 'p1' }];

        const location = getCompletionChecklist().find((item) => item.id === 'location');
        expect(location?.done).toBe(false);
        expect(isCompletionFormReady()).toBe(false);

        storeState.editForm.city = 'tehran';
        expect(getCompletionChecklist().find((item) => item.id === 'location')?.done).toBe(true);
        // Still incomplete until v2 tag categories + more_info are filled.
        expect(isCompletionFormReady()).toBe(false);
    });

    it('stays incomplete until all v2 tag categories and more_info are filled', () => {
        storeState.editForm = completeUnverifiedForm();
        storeState.editPhotos = [{ id: 'p1' }];

        expect(isCompletionFormReady()).toBe(false);
        expect(getCompletionChecklist().find((item) => item.id === 'own_tags_Personality')?.done).toBe(true);
        expect(getCompletionChecklist().find((item) => item.id === 'own_tags_Appearance')?.done).toBe(false);
        expect(getCompletionChecklist().find((item) => item.id === 'more_job')?.done).toBe(false);
    });

    it('stays incomplete for verified users when only one tag category is filled', () => {
        storeState.cachedProfile = { is_verified: true, more_info: null };
        storeState.editForm = blankForm({
            display_name: 'علی',
            bio: 'بیو',
            height: '180',
            looking_for: 'Casual',
            own_tag_ids: [2],
            own_tags_preview: [{ id: 2, name: 'ورزشکار', category: 'Habits' }],
        });
        storeState.editPhotos = [{ id: 'p1' }];

        expect(isCompletionFormReady()).toBe(false);
        expect(getCompletionChecklist().find((item) => item.id === 'own_tags_Habits')?.done).toBe(true);
    });

    it('keeps height invalid outside allowed range', () => {
        storeState.editForm = completeUnverifiedForm();
        storeState.editForm.height = '90';
        storeState.editPhotos = [{ id: 'p1' }];

        expect(getCompletionChecklist().find((item) => item.id === 'height')?.done).toBe(false);
        expect(isCompletionFormReady()).toBe(false);
    });

    it('counts more_info fields toward fill progress when present on cached profile', () => {
        storeState.editForm = completeUnverifiedForm();
        storeState.editPhotos = [{ id: 'p1' }];
        storeState.cachedProfile = {
            is_verified: false,
            more_info: {
                job: 'مهندس',
                education: 'UndergraduateDegree',
                field_of_study: null,
                exercise: 'Frequently',
                drinking: null,
                smoking: 'Never',
            },
        };

        const byId = Object.fromEntries(
            getCompletionChecklist().map((item) => [item.id, item.done]),
        );
        expect(byId.more_job).toBe(true);
        expect(byId.more_education).toBe(true);
        expect(byId.more_field_of_study).toBe(false);
        expect(byId.more_exercise).toBe(true);
        expect(byId.more_drinking).toBe(false);
        expect(byId.more_smoking).toBe(true);
    });

    it('exposes scroll selectors for checklist items', () => {
        const selectors = getCompletionChecklist().map((item) => item.scrollSelector);
        expect(selectors).toContain('[data-field="edit_photos"]');
        expect(selectors).toContain('[data-field="edit_looking_for"]');
        expect(selectors).toContain('[data-field="edit_location"]');
        expect(selectors).toContain('[data-field="edit_own_tags"]');
        expect(selectors).toContain('[data-field="edit_more_job"]');
    });
});
