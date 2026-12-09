import { beforeEach, describe, expect, it, vi } from 'vitest';
import { clearProfileViewCache } from '@/platform/lib/profileViewCache';
import type { UserListItem, UserProfile } from '@/platform/api/types';

const apiGet = vi.fn();
const showScreen = vi.fn();
const mapCoreProfile = vi.fn();

function sampleProfile(userId: number, displayName: string): UserProfile {
    return {
        user_id: userId,
        display_name: displayName,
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

let storeState: {
    cachedProfile: UserProfile | null;
    currentProfile: UserProfile | null;
    profileLoading: boolean;
    users: UserListItem[];
    likesList: Array<{ profile: UserProfile }>;
    setActiveBottomTab: ReturnType<typeof vi.fn>;
    setCurrentProfile: ReturnType<typeof vi.fn>;
    setProfileLoading: ReturnType<typeof vi.fn>;
    setCachedProfile: ReturnType<typeof vi.fn>;
    showToast: ReturnType<typeof vi.fn>;
};

vi.mock('@/platform/api/client', () => ({
    apiGet: (...args: unknown[]) => apiGet(...args),
    apiPost: vi.fn(),
    apiDelete: vi.fn(),
}));

vi.mock('@/platform/api/coreMappers', () => ({
    mapCoreProfile: (...args: unknown[]) => mapCoreProfile(...args),
    mapBlockedUsers: vi.fn(),
}));

vi.mock('./navigationController', () => ({
    showScreen: (...args: unknown[]) => showScreen(...args),
}));

vi.mock('@/features/chat/state/chatStore', () => ({
    useChatStore: { getState: () => ({ sessions: {}, inbox: [], setSession: vi.fn() }) },
}));

vi.mock('./usersController', () => ({
    loadUsersPage: vi.fn(),
}));

vi.mock('../helpers', async (importOriginal) => {
    const actual = await importOriginal<typeof import('../helpers')>();
    return {
        ...actual,
        getDeletedAvatarUrl: () => '/images/deleted-profile.svg',
    };
});

vi.mock('../state/strangerStore', () => ({
    useStrangerStore: { getState: () => storeState },
}));

import { openDeletedPartnerProfile, openMyProfile, openProfile } from './profileController';

describe('profileController SWR', () => {
    beforeEach(() => {
        clearProfileViewCache();
        apiGet.mockReset();
        showScreen.mockReset();
        mapCoreProfile.mockReset();

        storeState = {
            cachedProfile: sampleProfile(1, 'Me Cached'),
            currentProfile: null,
            profileLoading: true,
            users: [sampleProfile(42, 'Discovery User') as UserListItem],
            likesList: [],
            setActiveBottomTab: vi.fn(),
            setCurrentProfile: vi.fn((profile) => {
                storeState.currentProfile = profile;
            }),
            setProfileLoading: vi.fn((loading) => {
                storeState.profileLoading = loading;
            }),
            setCachedProfile: vi.fn((profile) => {
                storeState.cachedProfile = profile;
            }),
            showToast: vi.fn(),
        };
    });

    it('openProfile shows discovery seed immediately without skeleton', async () => {
        apiGet.mockResolvedValue({ display_name: 'Fresh From API' });
        mapCoreProfile.mockReturnValue(sampleProfile(42, 'Fresh From API'));

        await openProfile(42);

        expect(showScreen).toHaveBeenCalledWith('profile');
        expect(storeState.setCurrentProfile).toHaveBeenCalledWith(
            expect.objectContaining({ user_id: 42, display_name: 'Discovery User' }),
        );
        expect(storeState.setProfileLoading).toHaveBeenCalledWith(false);
        expect(apiGet).toHaveBeenCalledWith('/profile/42');
        expect(storeState.currentProfile).toEqual(
            expect.objectContaining({ display_name: 'Fresh From API' }),
        );
    });

    it('openProfile from discovery merges PublicProfile onto seed and keeps own_tags', async () => {
        storeState.users = [{
            ...sampleProfile(42, 'Discovery User'),
            own_tags: [{ id: 9, name: 'کنجکاو', category: 'Values', tag_id: 9 }],
            self_text: 'من آرامم',
            desired_text: 'دنبال کنجکاو',
        } as UserListItem];

        apiGet.mockResolvedValue({ display_name: 'Fresh From API', height: 175 });
        mapCoreProfile.mockReturnValue({
            ...sampleProfile(42, 'Fresh From API'),
            height: 175,
            // Fetch omitted own_tags — seed own_tags is preserved
        });

        await openProfile(42, { source: 'discovery' });

        expect(storeState.setProfileLoading).toHaveBeenCalledWith(false);
        expect(apiGet).toHaveBeenCalledWith('/profile/42');
        expect(storeState.currentProfile).toEqual(
            expect.objectContaining({
                display_name: 'Fresh From API',
                height: 175,
                own_tags: [{ id: 9, name: 'کنجکاو', category: 'Values', tag_id: 9 }],
                self_text: 'من آرامم',
                desired_text: 'دنبال کنجکاو',
            }),
        );
    });

    it('openProfile prefers own_tags from PublicProfile fetch when present', async () => {
        storeState.users = [{
            ...sampleProfile(42, 'Discovery User'),
            own_tags: [{ id: 9, name: 'قدیمی', category: 'Values', tag_id: 9 }],
        } as UserListItem];

        apiGet.mockResolvedValue({ display_name: 'Fresh From API' });
        mapCoreProfile.mockReturnValue({
            ...sampleProfile(42, 'Fresh From API'),
            own_tags: [{ id: 10, name: 'جدید', category: 'Values', tag_id: 10 }],
        });

        await openProfile(42, { source: 'discovery' });

        expect(storeState.currentProfile).toEqual(
            expect.objectContaining({
                own_tags: [{ id: 10, name: 'جدید', category: 'Values', tag_id: 10 }],
            }),
        );
    });

    it('openProfile from discovery with fresh cache merges own_tags without GET', async () => {
        const { putProfileViewCache } = await import('@/platform/lib/profileViewCache');
        putProfileViewCache(42, {
            ...sampleProfile(42, 'Cached'),
            height: 180,
            own_tags: [{ id: 2, name: 'ورزشی', category: 'Lifestyle', tag_id: 2 }],
        });
        storeState.users = [{
            ...sampleProfile(42, 'Discovery User'),
            own_tags: [{ id: 9, name: 'کنجکاو', category: 'Values', tag_id: 9 }],
        } as UserListItem];

        await openProfile(42, { source: 'discovery' });

        expect(apiGet).not.toHaveBeenCalled();
        expect(storeState.currentProfile).toEqual(
            expect.objectContaining({
                display_name: 'Cached',
                height: 180,
                own_tags: [{ id: 2, name: 'ورزشی', category: 'Lifestyle', tag_id: 2 }],
            }),
        );
    });

    it('openProfile prefers an own_tags seed over a tag-less discovery card', async () => {
        const tagged = {
            ...sampleProfile(42, 'Liked User'),
            own_tags: [{ id: 1, name: 'سحرخیز', category: 'Habits', tag_id: 1 }],
        };
        storeState.likesList = [{ profile: tagged }];
        apiGet.mockResolvedValue({ display_name: 'Fresh From API' });
        mapCoreProfile.mockReturnValue({
            ...sampleProfile(42, 'Fresh From API'),
            own_tags: [{ id: 1, name: 'سحرخیز', category: 'Habits', tag_id: 1 }],
        });

        await openProfile(42, { seed: tagged });

        expect(storeState.setCurrentProfile).toHaveBeenCalledWith(
            expect.objectContaining({
                user_id: 42,
                display_name: 'Liked User',
                own_tags: [{ id: 1, name: 'سحرخیز', category: 'Habits', tag_id: 1 }],
            }),
        );
        expect(apiGet).toHaveBeenCalledWith('/profile/42');
    });

    it('openProfile skips GET when fresh view-cache already has own_tags', async () => {
        const { putProfileViewCache } = await import('@/platform/lib/profileViewCache');
        putProfileViewCache(42, {
            ...sampleProfile(42, 'Cached Tagged'),
            own_tags: [{ id: 2, name: 'آرام', category: 'Personality', tag_id: 2 }],
        });

        await openProfile(42);

        expect(apiGet).not.toHaveBeenCalled();
        expect(storeState.currentProfile).toEqual(
            expect.objectContaining({
                display_name: 'Cached Tagged',
                own_tags: [{ id: 2, name: 'آرام', category: 'Personality', tag_id: 2 }],
            }),
        );
    });

    it('openProfile refetches when fresh view-cache has empty about-data', async () => {
        const { putProfileViewCache } = await import('@/platform/lib/profileViewCache');
        putProfileViewCache(42, sampleProfile(42, 'Cached Empty Tags'));

        apiGet.mockResolvedValue({ display_name: 'Fresh Tagged' });
        mapCoreProfile.mockReturnValue({
            ...sampleProfile(42, 'Fresh Tagged'),
            own_tags: [{ id: 5, name: 'صادق', category: 'Values', tag_id: 5 }],
        });

        await openProfile(42);

        expect(apiGet).toHaveBeenCalledWith('/profile/42');
        expect(storeState.currentProfile).toEqual(
            expect.objectContaining({
                display_name: 'Fresh Tagged',
                own_tags: [{ id: 5, name: 'صادق', category: 'Values', tag_id: 5 }],
            }),
        );
    });

    it('openMyProfile syncs cachedProfile after revalidate', async () => {
        apiGet.mockResolvedValue({ display_name: 'Me Fresh' });
        mapCoreProfile.mockReturnValue(sampleProfile(1, 'Me Fresh'));

        await openMyProfile();

        expect(apiGet).toHaveBeenCalledWith('/profile');
        expect(storeState.setProfileLoading).toHaveBeenCalledWith(false);
        expect(storeState.setCachedProfile).toHaveBeenCalledWith(
            expect.objectContaining({ display_name: 'Me Fresh' }),
        );
        expect(storeState.currentProfile).toEqual(
            expect.objectContaining({ display_name: 'Me Fresh' }),
        );
    });

    it('openMyProfile skips GET when fresh view-cache exists', async () => {
        const { putProfileViewCache } = await import('@/platform/lib/profileViewCache');
        putProfileViewCache(1, {
            ...sampleProfile(1, 'Me Tagged'),
            own_tags: [{ id: 3, name: 'ورزشی', category: 'Lifestyle', tag_id: 3 }],
        });

        await openMyProfile();

        expect(apiGet).not.toHaveBeenCalled();
        expect(storeState.currentProfile).toEqual(
            expect.objectContaining({
                display_name: 'Me Tagged',
                own_tags: [{ id: 3, name: 'ورزشی', category: 'Lifestyle', tag_id: 3 }],
            }),
        );
        expect(storeState.setCachedProfile).toHaveBeenCalledWith(
            expect.objectContaining({ display_name: 'Me Tagged' }),
        );
    });

    it('openProfile without seed keeps skeleton until API resolves', async () => {
        let resolveApi: (value: Record<string, unknown>) => void = () => {};
        apiGet.mockReturnValue(new Promise((resolve) => {
            resolveApi = resolve;
        }));

        const pending = openProfile(99);

        expect(storeState.setCurrentProfile).toHaveBeenCalledWith(null);
        expect(storeState.setProfileLoading).toHaveBeenCalledWith(true);

        mapCoreProfile.mockReturnValue(sampleProfile(99, 'Late User'));
        resolveApi({ display_name: 'Late User' });
        await pending;

        expect(storeState.currentProfile).toEqual(
            expect.objectContaining({ display_name: 'Late User' }),
        );
    });
});

describe('openDeletedPartnerProfile', () => {
    beforeEach(() => {
        clearProfileViewCache();
        apiGet.mockReset();
        showScreen.mockReset();

        storeState = {
            cachedProfile: sampleProfile(1, 'Me Cached'),
            currentProfile: null,
            profileLoading: true,
            users: [],
            likesList: [],
            setActiveBottomTab: vi.fn(),
            setCurrentProfile: vi.fn((profile) => {
                storeState.currentProfile = profile;
            }),
            setProfileLoading: vi.fn((loading) => {
                storeState.profileLoading = loading;
            }),
            setCachedProfile: vi.fn((profile) => {
                storeState.cachedProfile = profile;
            }),
            showToast: vi.fn(),
        };
    });

    it('seeds deleted stub without calling Core and clears loading', () => {
        openDeletedPartnerProfile({ id: 77, display_name: 'Deleted account' });

        expect(apiGet).not.toHaveBeenCalled();
        expect(showScreen).toHaveBeenCalledWith('profile');
        expect(storeState.profileLoading).toBe(false);
        expect(storeState.currentProfile).toEqual(
            expect.objectContaining({
                user_id: 77,
                display_name: 'حساب حذف شده',
                account_status: 'Deleted',
                avatar_url: '/images/deleted-profile.svg',
                photos: [],
                chat_session: null,
            }),
        );
    });

    it('always uses Persian deleted label even when Core sends English', () => {
        openDeletedPartnerProfile({ id: 88, display_name: 'Deleted account' });

        expect(storeState.currentProfile).toEqual(
            expect.objectContaining({
                user_id: 88,
                display_name: 'حساب حذف شده',
                account_status: 'Deleted',
            }),
        );
        expect(apiGet).not.toHaveBeenCalled();
    });

    it('no-ops when partner id is missing', () => {
        openDeletedPartnerProfile({ id: null, display_name: 'x' });

        expect(showScreen).not.toHaveBeenCalled();
        expect(storeState.setCurrentProfile).not.toHaveBeenCalled();
        expect(apiGet).not.toHaveBeenCalled();
    });
});
