import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const navigateTo = vi.fn();
const backButton = {
    show: vi.fn(),
    hide: vi.fn(),
    onClick: vi.fn(),
    offClick: vi.fn(),
};

vi.mock('@/platform/navigation', () => ({
    navigateTo: (...args: unknown[]) => navigateTo(...args),
}));

vi.mock('@/platform/telegram/mockTelegramWebApp', () => ({
    resolveTelegramWebApp: () => ({ BackButton: backButton }),
}));

vi.mock('@/platform/api/endpoints', () => ({
    routes: {
        chatInbox: '/miniapp/chat',
        strangerChat: '/miniapp/stranger-chat',
        discover: '/miniapp/discover',
        profileView: '/miniapp/profile_view',
        profileEdit: '/miniapp/profile_edit',
        wallet: '/miniapp/wallet',
        plans: '/miniapp/plans',
        settings: '/miniapp/settings',
    },
}));

const resolveShellPathMock = vi.fn(() => null);
const openEditProfile = vi.fn(async () => undefined);
const openPlans = vi.fn();
const openReferral = vi.fn(async () => undefined);
const openBlockedUsers = vi.fn(async () => undefined);
const openOwnTagsWizard = vi.fn(async () => undefined);
const openDesiredTagsPage = vi.fn(async () => undefined);
const refreshMyCachedProfile = vi.fn(async () => undefined);

vi.mock('@/platform/api/pageRoutes', () => ({
    isShellPath: (path: string) =>
        path.startsWith('/miniapp/')
        && !path.startsWith('/miniapp/chat')
        && !path.startsWith('/miniapp/support'),
    pathForScreen: (screen: string, tab = 'discover') => {
        if (screen === 'users' || screen === 'loading') {
            return tab === 'discover' ? '/miniapp/discover' : `/miniapp/${tab}`;
        }
        if (screen === 'profile') {
            return '/miniapp/profile_view';
        }
        if (screen === 'edit') {
            return '/miniapp/profile_edit';
        }
        if (screen === 'payment-result') {
            return '/miniapp/payment_result';
        }
        if (screen === 'delete-account') {
            return '/miniapp/delete_account';
        }
        return `/miniapp/${screen}`;
    },
    pathForTab: (tab: string) => {
        if (tab === 'discover') {
            return '/miniapp/discover';
        }
        if (tab === 'tag-pair-match') {
            return '/miniapp/match';
        }
        if (tab === 'chat') {
            return '/miniapp/chat';
        }
        return `/miniapp/${tab}`;
    },
    resolveShellPath: (...args: unknown[]) => resolveShellPathMock(...args),
}));

vi.mock('./chatSessionsController', () => ({
    loadChatSessionsPage: vi.fn(),
}));

vi.mock('./profileController', () => ({
    refreshMyCachedProfile: (...args: unknown[]) => refreshMyCachedProfile(...args),
    openBlockedUsers: (...args: unknown[]) => openBlockedUsers(...args),
}));

vi.mock('./usersController', () => ({
    loadUsersPage: vi.fn(),
    isDiscoveryPeriodExpired: () => false,
}));

vi.mock('./editProfileController', () => ({
    openEditProfile: (...args: unknown[]) => openEditProfile(...args),
}));

vi.mock('./plansController', () => ({
    openPlans: (...args: unknown[]) => openPlans(...args),
}));

vi.mock('./referralController', () => ({
    openReferral: (...args: unknown[]) => openReferral(...args),
}));

vi.mock('./ownTagsController', () => ({
    openOwnTagsWizard: (...args: unknown[]) => openOwnTagsWizard(...args),
}));

vi.mock('./desiredTagsController', () => ({
    openDesiredTagsPage: (...args: unknown[]) => openDesiredTagsPage(...args),
}));
type StoreState = {
    currentScreen: string;
    activeBottomTab: string;
    profileReturnRoute: string | null;
    plansReturnTab: string | null;
    setScreen: (screen: string) => void;
    setCurrentProfile: ReturnType<typeof vi.fn>;
    setProfileReturnRoute: ReturnType<typeof vi.fn>;
    setPlansReturnTab: ReturnType<typeof vi.fn>;
    setEditRemoveAvatar: ReturnType<typeof vi.fn>;
    setActiveBottomTab: ReturnType<typeof vi.fn>;
};

let storeState: StoreState;

vi.mock('../state/strangerStore', () => ({
    useStrangerStore: {
        getState: () => storeState,
    },
}));

type HistoryEntry = { state: Record<string, unknown>; url: string };

/** Minimal history + window stub so tests run in Vitest's default node environment. */
function installWindowHistoryMock(pathname = '/miniapp/discover'): {
    history: History;
    popstateListeners: Set<() => void>;
} {
    const stack: HistoryEntry[] = [{ state: {}, url: pathname }];
    let index = 0;
    const popstateListeners = new Set<() => void>();

    const history = {
        get state() {
            return stack[index].state;
        },
        get length() {
            return stack.length;
        },
        replaceState(state: object, _title: string, url?: string | null) {
            stack[index] = {
                state: { ...(state as Record<string, unknown>) },
                url: typeof url === 'string' && url ? url : stack[index].url,
            };
        },
        pushState(state: object, _title: string, url?: string | null) {
            stack.splice(index + 1);
            stack.push({
                state: { ...(state as Record<string, unknown>) },
                url: typeof url === 'string' && url ? url : stack[index].url,
            });
            index = stack.length - 1;
        },
        back() {
            if (index <= 0) {
                return;
            }
            index -= 1;
            for (const listener of popstateListeners) {
                listener();
            }
        },
    } as History;

    const windowStub = {
        history,
        location: {
            get pathname() {
                return stack[index].url;
            },
        },
        addEventListener(type: string, listener: EventListenerOrEventListenerObject) {
            if (type === 'popstate') {
                popstateListeners.add(listener as () => void);
            }
        },
        removeEventListener(type: string, listener: EventListenerOrEventListenerObject) {
            if (type === 'popstate') {
                popstateListeners.delete(listener as () => void);
            }
        },
    };

    vi.stubGlobal('window', windowStub);

    return { history, popstateListeners };
}

import {
    __resetHistorySyncForTests,
    applyShellPathFromLocation,
    goBack,
    setOverlayLeaveGuard,
    showScreen,
    wireBackButton,
} from './navigationController';

describe('navigationController history sync', () => {
    beforeEach(() => {
        __resetHistorySyncForTests();
        navigateTo.mockReset();
        resolveShellPathMock.mockReset();
        resolveShellPathMock.mockReturnValue(null);
        openEditProfile.mockReset();
        openEditProfile.mockResolvedValue(undefined);
        openPlans.mockReset();
        openReferral.mockReset();
        openReferral.mockResolvedValue(undefined);
        openBlockedUsers.mockReset();
        openBlockedUsers.mockResolvedValue(undefined);
        openOwnTagsWizard.mockReset();
        openOwnTagsWizard.mockResolvedValue(undefined);
        openDesiredTagsPage.mockReset();
        openDesiredTagsPage.mockResolvedValue(undefined);
        refreshMyCachedProfile.mockReset();
        refreshMyCachedProfile.mockResolvedValue(undefined);
        backButton.show.mockReset();
        backButton.hide.mockReset();
        backButton.onClick.mockReset();
        backButton.offClick.mockReset();

        installWindowHistoryMock();

        // Mirror React Router v7: navigate(state) is stored under history.state.usr.
        let historyIdx = 0;
        navigateTo.mockImplementation((to: string, options?: { state?: Record<string, unknown>; replace?: boolean }) => {
            const wrapped = {
                usr: options?.state ?? null,
                key: 'test',
                idx: options?.replace ? historyIdx : ++historyIdx,
            };
            if (options?.replace) {
                window.history.replaceState(wrapped, '', to);
            } else {
                window.history.pushState(wrapped, '', to);
            }
        });

        storeState = {
            currentScreen: 'users',
            activeBottomTab: 'discover',
            profileReturnRoute: null,
            plansReturnTab: null,
            setScreen: (screen: string) => {
                storeState.currentScreen = screen;
            },
            setCurrentProfile: vi.fn(),
            setProfileReturnRoute: vi.fn((route: string | null) => {
                storeState.profileReturnRoute = route;
            }),
            setPlansReturnTab: vi.fn((tab: string | null) => {
                storeState.plansReturnTab = tab;
            }),
            setEditRemoveAvatar: vi.fn(),
            setActiveBottomTab: vi.fn((tab: string) => {
                storeState.activeBottomTab = tab;
            }),
        };
    });

    afterEach(() => {
        vi.unstubAllGlobals();
        vi.restoreAllMocks();
    });

    it('pushes overlay history when opening profile from discovery', () => {
        showScreen('profile');

        expect(storeState.currentScreen).toBe('profile');
        expect(navigateTo).toHaveBeenCalledWith('/miniapp/profile_view', {
            state: { strangerOverlay: true, strangerScreen: 'profile' },
        });
        expect(window.history.state).toMatchObject({
            usr: { strangerOverlay: true, strangerScreen: 'profile' },
        });
        expect(backButton.show).toHaveBeenCalled();
    });

    it('browser popstate closes profile back to discovery without leaving the shell', () => {
        const cleanup = wireBackButton();
        showScreen('profile');
        expect(storeState.currentScreen).toBe('profile');
        navigateTo.mockClear();

        window.history.back();

        expect(storeState.currentScreen).toBe('users');
        expect(storeState.setCurrentProfile).toHaveBeenCalledWith(null);
        expect(window.location.pathname).toBe('/miniapp/discover');

        cleanup();
    });

    it('Telegram goBack pops overlay history then returns to previous tab screen', () => {
        const cleanup = wireBackButton();
        showScreen('profile');

        const backSpy = vi.spyOn(window.history, 'back');
        goBack();
        expect(backSpy).toHaveBeenCalled();
        expect(storeState.currentScreen).toBe('users');
        expect(storeState.setActiveBottomTab).toHaveBeenCalledWith('discover');
        expect(window.location.pathname).toBe('/miniapp/discover');

        cleanup();
    });

    it('programmatic close after failed profile pops the overlay entry', () => {
        const cleanup = wireBackButton();
        showScreen('profile');
        expect(window.history.state).toMatchObject({
            usr: { strangerOverlay: true },
        });

        const backSpy = vi.spyOn(window.history, 'back');
        showScreen('users');

        expect(storeState.currentScreen).toBe('users');
        expect(backSpy).toHaveBeenCalled();
        expect(window.history.state).not.toMatchObject({
            usr: { strangerOverlay: true },
        });
        cleanup();
    });

    it('goBack without overlay history entry syncs the tab URL (deep-link / refresh)', () => {
        // Cold-open overlay: UI on settings, address bar already on /miniapp/settings,
        // but no strangerOverlay history frame was pushed.
        installWindowHistoryMock('/miniapp/settings');
        // Re-bind navigateTo to the fresh history stub (beforeEach wired the previous one).
        navigateTo.mockImplementation((to: string, options?: { state?: Record<string, unknown>; replace?: boolean }) => {
            const wrapped = { usr: options?.state ?? null, key: 'test', idx: 0 };
            if (options?.replace) {
                window.history.replaceState(wrapped, '', to);
            } else {
                window.history.pushState(wrapped, '', to);
            }
        });
        storeState.currentScreen = 'settings';
        storeState.activeBottomTab = 'discover';
        const cleanup = wireBackButton();
        navigateTo.mockClear();

        goBack();

        expect(storeState.currentScreen).toBe('users');
        expect(window.location.pathname).toBe('/miniapp/discover');
        expect(navigateTo).toHaveBeenCalledWith('/miniapp/discover', { replace: true });
        cleanup();
    });

    it('goBack from profile opened from likes tab restores likes tab', () => {
        const cleanup = wireBackButton();
        storeState.activeBottomTab = 'likes';
        showScreen('profile');
        navigateTo.mockClear();

        goBack();

        expect(storeState.currentScreen).toBe('users');
        expect(storeState.setActiveBottomTab).toHaveBeenCalledWith('likes');
        cleanup();
    });

    it('goBack from profile with chat thread returnRoute navigates to that thread', () => {
        const cleanup = wireBackButton();
        storeState.profileReturnRoute = '/miniapp/chat/42';
        showScreen('profile');
        navigateTo.mockClear();

        goBack();

        expect(storeState.currentScreen).toBe('users');
        expect(navigateTo).toHaveBeenCalledWith('/miniapp/chat/42');
        cleanup();
    });

    it('goBack maps legacy likes profileReturnRoute to the likes tab', () => {
        const cleanup = wireBackButton();
        storeState.activeBottomTab = 'discover';
        storeState.profileReturnRoute = 'likes';
        showScreen('profile');
        navigateTo.mockClear();

        goBack();

        expect(storeState.currentScreen).toBe('users');
        expect(storeState.setActiveBottomTab).toHaveBeenCalledWith('likes');
        cleanup();
    });

    it('goBack from plans returns to the prior tab', () => {
        const cleanup = wireBackButton();
        storeState.activeBottomTab = 'discover';
        showScreen('plans');

        goBack();

        expect(storeState.currentScreen).toBe('users');
        expect(storeState.setActiveBottomTab).toHaveBeenCalledWith('discover');
        cleanup();
    });

    it('goBack stays on overlay when leave guard returns false', () => {
        const cleanup = wireBackButton();
        const guard = vi.fn(() => false);
        setOverlayLeaveGuard(guard);
        showScreen('settings');

        goBack();

        expect(guard).toHaveBeenCalled();
        expect(storeState.currentScreen).toBe('settings');
        cleanup();
    });

    it('applyShellPathFromLocation hydrates profile edit via openEditProfile', async () => {
        resolveShellPathMock.mockReturnValue({ kind: 'screen', screen: 'edit' });

        const ok = await applyShellPathFromLocation('/miniapp/profile_edit');

        expect(ok).toBe(true);
        expect(openEditProfile).toHaveBeenCalledTimes(1);
        expect(navigateTo).not.toHaveBeenCalled();
    });
});
