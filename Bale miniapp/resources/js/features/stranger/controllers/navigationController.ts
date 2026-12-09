import { resolveTelegramWebApp } from '@/platform/telegram/mockTelegramWebApp';
import type { HomeTab, ScreenName } from '@/platform/api/types';
import { routes } from '@/platform/api/endpoints';
import { isShellPath, pathForScreen, pathForTab, resolveShellPath } from '@/platform/api/pageRoutes';
import { navigateTo } from '@/platform/navigation';
import { resetDiscoveryScroller, saveDiscoveryScrollIfActive } from '../helpers/gridDiscoveryScroll';
import type { BottomTab } from '../state/strangerStore';
import { useStrangerStore } from '../state/strangerStore';
import { loadChatSessionsPage } from './chatSessionsController';
import { refreshMyCachedProfile } from './profileController';
import { loadUsersPage, isDiscoveryPeriodExpired } from './usersController';

/** Marker on history.state so browser Back closes stranger overlays instead of leaving the shell. */
const OVERLAY_FLAG = 'strangerOverlay' as const;

/** Skip URL writes during bootstrap / cold apply from pathname. */
let urlSyncPaused = false;

export function pauseUrlSync(): void {
    urlSyncPaused = true;
}

export function resumeUrlSync(): void {
    urlSyncPaused = false;
}

/** When true, showScreen must not push/pop — UI is already being synced from a popstate. */
let syncingFromPopstate = false;

/** When true, applyGoBack is restoring a prior screen — do not push a new overlay frame. */
let restoringFromBack = false;

/**
 * Stack of overlay screens with the exact place to restore on back.
 * Mirrors history.pushState overlays so Telegram/browser Back returns to the
 * previous screen (not a hardcoded destination).
 */
type OverlayFrame = {
    screen: ScreenName;
    returnScreen: ScreenName;
    returnTab: BottomTab;
    /** React Router path outside the stranger shell (e.g. chat inbox / thread). */
    returnRoute: string | null;
};

let overlayStack: OverlayFrame[] = [];

/**
 * Optional overlay leave interceptor (Telegram / browser / header Back).
 * Return false to keep the overlay open (e.g. unsaved Desired tags).
 */
let overlayLeaveGuard: (() => boolean) | null = null;

export function setOverlayLeaveGuard(guard: (() => boolean) | null): void {
    overlayLeaveGuard = guard;
}

function shouldBlockOverlayLeave(): boolean {
    return overlayLeaveGuard?.() === false;
}

function isRootScreen(screen: ScreenName): boolean {
    return screen === 'users' || screen === 'loading';
}

/**
 * React Router v6/v7 stores navigate(..., { state }) under history.state.usr
 * (alongside idx/key). Unit tests and non-RR pushes may put flags at the top
 * level — accept both so Telegram Back can call history.back() and keep the
 * address bar aligned with the restored screen.
 */
function readHistoryUserState(state: unknown): Record<string, unknown> | null {
    if (typeof state !== 'object' || state === null) {
        return null;
    }
    const record = state as Record<string, unknown>;
    if (typeof record.usr === 'object' && record.usr !== null) {
        return record.usr as Record<string, unknown>;
    }
    return record;
}

function isStrangerOverlayState(state: unknown): boolean {
    return readHistoryUserState(state)?.[OVERLAY_FLAG] === true;
}

function isExternalPath(route: string | null | undefined): route is string {
    return typeof route === 'string' && route.startsWith('/');
}

function pushOverlayHistory(screen: ScreenName): void {
    if (urlSyncPaused) {
        return;
    }
    const tab = useStrangerStore.getState().activeBottomTab;
    const path = pathForScreen(screen, tab);
    if (window.location.pathname === path) {
        return;
    }
    navigateTo(path, {
        state: { [OVERLAY_FLAG]: true, strangerScreen: screen },
    });
}

function syncTabUrl(tab: BottomTab, replace = true): void {
    if (urlSyncPaused) {
        return;
    }
    const path = pathForTab(tab);
    if (window.location.pathname === path) {
        return;
    }
    navigateTo(path, { replace });
}

function captureExternalReturnRoute(): string | null {
    const path = window.location.pathname;
    if (path.startsWith(routes.chatInbox) || path.startsWith('/miniapp/support/')) {
        return path;
    }

    const explicit = useStrangerStore.getState().profileReturnRoute;
    if (isExternalPath(explicit) && !isShellPath(explicit)) {
        return explicit;
    }

    return null;
}

function resolveReturnScreen(newScreen: ScreenName, prevScreen: ScreenName): ScreenName {
    const explicit = useStrangerStore.getState().profileReturnRoute;
    // Profile opened from likes tab — restore root users screen (likes is a bottom tab).
    if (newScreen === 'profile' && explicit === 'likes') {
        return 'users';
    }
    return prevScreen;
}

function cleanupLeavingScreen(screen: ScreenName): void {
    const store = useStrangerStore.getState();

    if (screen === 'edit') {
        store.setEditRemoveAvatar(false);
    }

    if (screen === 'profile') {
        store.setCurrentProfile(null);
        store.setProfileReturnRoute(null);
    }

    if (screen === 'likes') {
        store.setProfileReturnRoute(null);
    }

    if (screen === 'plans' || screen === 'payment-result') {
        store.setPlansReturnTab(null);
    }

    if (screen === 'delete-account') {
        // Discard in-progress survey answers when leaving (except farewell closes the app).
        void import('./deleteAccountController').then((m) => {
            if (m.getDeleteAccountState().phase !== 'farewell') {
                m.resetDeleteAccountState();
            }
        });
        setOverlayLeaveGuard(null);
    }
}

/**
 * Apply screen change and keep the browser history stack aligned with stranger overlays.
 * Telegram Back and browser Back both end up closing overlays via popstate + applyGoBack.
 */
export function showScreen(screen: Parameters<ReturnType<typeof useStrangerStore.getState>['setScreen']>[0]): void {
    const store = useStrangerStore.getState();
    const prev = store.currentScreen;
    const prevTab = store.activeBottomTab;
    const skipHistory = syncingFromPopstate || restoringFromBack;

    if (!skipHistory && !isRootScreen(screen) && screen !== prev) {
        const explicit = store.profileReturnRoute;
        overlayStack.push({
            screen,
            returnScreen: resolveReturnScreen(screen, prev),
            returnTab: screen === 'profile' && explicit === 'likes' ? 'likes' : prevTab,
            returnRoute: captureExternalReturnRoute(),
        });
        // External route was copied onto the frame — avoid leaking into later opens.
        if (isExternalPath(store.profileReturnRoute)) {
            store.setProfileReturnRoute(null);
        }
        pushOverlayHistory(screen);
    }

    store.setScreen(screen);

    const wa = resolveTelegramWebApp();
    if (isRootScreen(screen)) {
        wa.BackButton.hide();
    } else {
        wa.BackButton.show();
    }

    if (skipHistory) {
        return;
    }

    // Programmatic close to root: drop overlay frames and pop matching history.
    if (isRootScreen(screen) && !isRootScreen(prev)) {
        overlayStack = [];
        if (isStrangerOverlayState(window.history.state)) {
            window.history.back();
        } else {
            syncTabUrl(store.activeBottomTab, true);
        }
        return;
    }

    // Tab stays on root — keep the address bar on the active tab path.
    if (isRootScreen(screen)) {
        syncTabUrl(store.activeBottomTab, true);
    }
}



export function switchBottomTab(tab: BottomTab): void {
    const store = useStrangerStore.getState();
    const prevTab = store.activeBottomTab;

    if (tab === 'likes' && !store.likesEnabled && !store.profileViewsEnabled) {
        store.showToast('این قابلیت فعلاً غیرفعال است.', 'warning');
        return;
    }

    if (prevTab === 'discover' && tab !== 'discover') {
        saveDiscoveryScrollIfActive();
        resetDiscoveryScroller();
    }

    store.setActiveBottomTab(tab);
    showScreen('users');
    syncTabUrl(tab, true);
    if (tab === 'discover') {
        store.setActiveHomeTab('users');
        const needsRefresh = (store.users.length === 0 || isDiscoveryPeriodExpired())
            && !store.usersLoading;
        if (needsRefresh) {
            loadUsersPage(false, {
                skipCache: isDiscoveryPeriodExpired(),
            }).catch((err) => {
                store.showToast(err instanceof Error ? err.message : 'خطا', 'error');
            });
        }
        return;
    }

    if (tab === 'likes') {
        void import('./likesController').then((m) => {
            void m.loadLikesReceived();
        });
        void import('./profileViewsController').then((m) => {
            if (useStrangerStore.getState().likesInboxTab === 'views') {
                void m.loadProfileViewsReceived();
            }
        });
        return;
    }

    if (tab === 'chat') {
        store.setChatSessions([], false);
        store.setChatSessionsPagination(0, 1, 0);
        loadChatSessionsPage(false).catch((err) => {
            store.showToast(err instanceof Error ? err.message : 'خطا', 'error');
        });
        return;
    }

    if (tab === 'profile') {
        refreshMyCachedProfile().catch(() => undefined);
    }
}

/**
 * After a UI-only back (no history.back), force the address bar to match the
 * restored screen. Skipped during popstate — the browser already updated the URL.
 */
function syncUrlAfterUiBack(): void {
    if (syncingFromPopstate || urlSyncPaused) {
        return;
    }
    const store = useStrangerStore.getState();
    const screen = store.currentScreen;
    const tab = store.activeBottomTab;
    const path = pathForScreen(screen, tab);
    if (window.location.pathname === path) {
        return;
    }
    if (isRootScreen(screen)) {
        syncTabUrl(tab, true);
        return;
    }
    navigateTo(path, {
        replace: true,
        state: { [OVERLAY_FLAG]: true, strangerScreen: screen },
    });
}

/** UI-only back navigation (no history.back). Used from popstate and when there is no overlay entry. */
function applyGoBack(): void {
    const store = useStrangerStore.getState();
    const leaving = store.currentScreen;
    const frame = overlayStack.pop() ?? null;

    cleanupLeavingScreen(leaving);

    restoringFromBack = true;
    try {
        if (!frame) {
            showScreen('users');
            syncUrlAfterUiBack();
            return;
        }

        store.setActiveBottomTab(frame.returnTab);

        if (isExternalPath(frame.returnRoute)) {
            showScreen('users');
            navigateTo(frame.returnRoute);
            return;
        }

        // Restore prior overlay or root tab screen.
        // Legacy overlay frames may still name `likes` as a screen — map to the likes tab.
        if (frame.returnScreen === 'likes') {
            store.setActiveBottomTab('likes');
            showScreen('users');
            syncUrlAfterUiBack();
            return;
        }

        showScreen(frame.returnScreen);
        syncUrlAfterUiBack();
    } finally {
        restoringFromBack = false;
    }
}

export function goBack(): void {
    if (shouldBlockOverlayLeave()) {
        return;
    }
    // Prefer popping our overlay entry so Telegram Back and browser Back stay aligned.
    if (isSubScreen() && isStrangerOverlayState(window.history.state)) {
        window.history.back();
        return;
    }
    applyGoBack();
}

function onPopState(): void {
    if (!isSubScreen()) {
        return;
    }

    if (shouldBlockOverlayLeave()) {
        // History already stepped back — restore the overlay frame.
        const screen = useStrangerStore.getState().currentScreen;
        pushOverlayHistory(screen);
        return;
    }

    syncingFromPopstate = true;
    try {
        applyGoBack();
    } finally {
        syncingFromPopstate = false;
    }
}

export function wireBackButton(): () => void {
    const wa = resolveTelegramWebApp();
    const handler = () => goBack();
    wa.BackButton.onClick(handler);
    window.addEventListener('popstate', onPopState);
    return () => {
        wa.BackButton.offClick(handler);
        window.removeEventListener('popstate', onPopState);
    };
}

export function isSubScreen(): boolean {
    const screen = useStrangerStore.getState().currentScreen;
    return !isRootScreen(screen);
}

/**
 * Apply the current address-bar path onto the stranger store (deep link / refresh).
 * Does not push history. Call after bootstrap with URL sync paused or resumed carefully.
 *
 * Data-heavy screens use the same openers as in-app navigation so refresh hydrates
 * (e.g. edit form via openEditProfile) instead of a bare empty showScreen.
 */
export async function applyShellPathFromLocation(
    pathname = window.location.pathname,
): Promise<boolean> {
    const resolved = resolveShellPath(pathname);
    if (!resolved) {
        return false;
    }

    const store = useStrangerStore.getState();
    restoringFromBack = true;
    try {
        if (resolved.kind === 'tab') {
            store.setActiveBottomTab(resolved.tab);
            showScreen('users');
            if (resolved.tab === 'likes') {
                void import('./likesController').then((m) => {
                    void m.loadLikesReceived();
                });
            }
            if (resolved.tab === 'profile') {
                refreshMyCachedProfile().catch(() => undefined);
            }
            return true;
        }

        switch (resolved.screen) {
            case 'edit':
                await import('./editProfileController').then((m) => m.openEditProfile());
                return true;
            case 'plans':
                (await import('./plansController')).openPlans();
                return true;
            case 'referral':
                await import('./referralController').then((m) => m.openReferral());
                return true;
            case 'blocked':
                await import('./profileController').then((m) => m.openBlockedUsers());
                return true;
            case 'own-tags':
                await import('./ownTagsController').then((m) => m.openOwnTagsWizard());
                return true;
            case 'desired-tags':
                await import('./desiredTagsController').then((m) => m.openDesiredTagsPage());
                return true;
            default:
                showScreen(resolved.screen);
                return true;
        }
    } finally {
        restoringFromBack = false;
    }
}

/** @deprecated HomeTab retained for header helpers; unused for likes. */
export type { HomeTab };

/** Test-only: reset history sync guards between unit tests. */
export function __resetHistorySyncForTests(): void {
    syncingFromPopstate = false;
    restoringFromBack = false;
    overlayStack = [];
    overlayLeaveGuard = null;
    urlSyncPaused = false;
}
