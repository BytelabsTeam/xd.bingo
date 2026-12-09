import { beforeEach, describe, expect, it, vi } from 'vitest';

const recordProfileView = vi.fn();

let storeState: {
    profileViewsEnabled: boolean;
    primaryFaceReady: boolean;
    cachedProfile: { user_id: number; display_name: string } | null;
    setProfileViewsEnabled: ReturnType<typeof vi.fn>;
    setPrimaryFaceRequiredOpen: ReturnType<typeof vi.fn>;
};

vi.mock('@/features/stranger/api/profileViewsApi', () => ({
    recordProfileView: (...args: unknown[]) => recordProfileView(...args),
    fetchProfileViewsMeta: vi.fn(),
    fetchProfileViewsReceived: vi.fn(),
    unlockProfileView: vi.fn(),
    isProfileViewsFeatureDisabledError: vi.fn(() => false),
}));

vi.mock('@/platform/api/endpoints', () => ({
    routes: { strangerChat: '/miniapp/stranger-chat', likes: '/miniapp/likes' },
    chatThreadPath: (id: number) => `/chat/${id}`,
}));

vi.mock('@/platform/api/pageRoutes', () => ({
    isShellPath: (path: string) => path.startsWith('/miniapp/stranger-chat') || path.startsWith('/miniapp/likes') || path.startsWith('/miniapp/discover'),
}));

vi.mock('@/platform/navigation', () => ({
    navigateTo: vi.fn(),
}));

vi.mock('@/platform/errors/featureDisabled', () => ({
    handleFeatureDisabled: vi.fn(),
}));

vi.mock('@/platform/errors/planGate', () => ({
    handlePlanGate: vi.fn(),
    isPlanGateError: vi.fn(() => false),
}));

vi.mock('./navigationController', () => ({
    switchBottomTab: vi.fn(),
}));

vi.mock('./profileController', () => ({
    openProfile: vi.fn(),
}));

vi.mock('../state/strangerStore', () => ({
    useStrangerStore: { getState: () => storeState },
}));

import { maybeRecordProfileView } from './profileViewsController';

describe('maybeRecordProfileView', () => {
    beforeEach(() => {
        recordProfileView.mockReset();
        storeState = {
            profileViewsEnabled: true,
            primaryFaceReady: true,
            cachedProfile: {
                user_id: 10,
                display_name: 'Me',
            },
            setProfileViewsEnabled: vi.fn(),
            setPrimaryFaceRequiredOpen: vi.fn(),
        };
    });

    it('records a view for another member when feature is enabled', () => {
        recordProfileView.mockResolvedValue({
            profile_view_id: 1,
            viewed_user_id: 42,
            created: true,
            last_viewed_at: null,
        });
        maybeRecordProfileView(42);
        expect(recordProfileView).toHaveBeenCalledWith(42);
    });

    it('skips own profile', () => {
        maybeRecordProfileView(10);
        expect(recordProfileView).not.toHaveBeenCalled();
    });

    it('skips when feature is disabled', () => {
        storeState.profileViewsEnabled = false;
        maybeRecordProfileView(42);
        expect(recordProfileView).not.toHaveBeenCalled();
    });

    it('skips invalid user ids', () => {
        maybeRecordProfileView(0);
        maybeRecordProfileView(-1);
        expect(recordProfileView).not.toHaveBeenCalled();
    });

    it('skips and opens the primary-face modal when not ready', () => {
        storeState.primaryFaceReady = false;
        maybeRecordProfileView(42);
        expect(recordProfileView).not.toHaveBeenCalled();
        expect(storeState.setPrimaryFaceRequiredOpen).toHaveBeenCalledWith(true);
    });
});
