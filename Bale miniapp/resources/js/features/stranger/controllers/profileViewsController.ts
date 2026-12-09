import {
    fetchProfileViewsMeta,
    fetchProfileViewsReceived,
    isProfileViewsFeatureDisabledError,
    recordProfileView,
    unlockProfileView,
    type ProfileViewReceivedItem,
} from '@/features/stranger/api/profileViewsApi';
import { routes } from '@/platform/api/endpoints';
import { isShellPath } from '@/platform/api/pageRoutes';
import { handlePlanGate, isPlanGateError } from '@/platform/errors/planGate';
import { handleFeatureDisabled } from '@/platform/errors/featureDisabled';
import { navigateTo } from '@/platform/navigation';
import { requirePrimaryFaceReady } from '@/features/stranger/helpers/primaryFace';
import { useStrangerStore, type LikesInboxTab } from '../state/strangerStore';
import { switchBottomTab } from './navigationController';
import { openProfile } from './profileController';

const PENDING_PROFILE_VIEWS_KEY = 'nahsenas_pending_profile_views';

/** True when something asked to open Views after stranger shell mounts/bootstraps. */
export function consumePendingProfileViewsScreen(): boolean {
    try {
        if (sessionStorage.getItem(PENDING_PROFILE_VIEWS_KEY) === '1') {
            sessionStorage.removeItem(PENDING_PROFILE_VIEWS_KEY);
            return true;
        }
    } catch {
        // sessionStorage may be unavailable in some WebView modes
    }
    return false;
}

function markPendingProfileViewsScreen(): void {
    try {
        sessionStorage.setItem(PENDING_PROFILE_VIEWS_KEY, '1');
    } catch {
        // ignore
    }
}

export function openProfileViewsScreen(): void {
    openLikesInbox({ tab: 'views' });
}

export function openLikesInbox(options?: { tab?: LikesInboxTab }): void {
    const store = useStrangerStore.getState();
    const tab = options?.tab ?? 'likes';
    const likesOk = store.likesEnabled;
    const viewsOk = store.profileViewsEnabled;

    if (tab === 'views' && !viewsOk) {
        store.showToast('این قابلیت فعلاً غیرفعال است.', 'warning');
        return;
    }
    if (tab === 'likes' && !likesOk && !viewsOk) {
        store.showToast('این قابلیت فعلاً غیرفعال است.', 'warning');
        return;
    }
    if (!likesOk && !viewsOk) {
        store.showToast('این قابلیت فعلاً غیرفعال است.', 'warning');
        return;
    }

    const resolvedTab: LikesInboxTab = tab === 'views' && viewsOk
        ? 'views'
        : likesOk
            ? 'likes'
            : 'views';

    store.setLikesInboxTab(resolvedTab);

    const path = window.location.pathname;
    const onStrangerShell = isShellPath(path);

    if (!onStrangerShell) {
        if (resolvedTab === 'views') {
            markPendingProfileViewsScreen();
        } else {
            try {
                sessionStorage.setItem('nahsenas_pending_likes', '1');
            } catch {
                // ignore
            }
        }
        navigateTo(routes.likes);
        return;
    }

    switchBottomTab('likes');
}

function patchProfileViewsLockedCount(delta: number): void {
    const store = useStrangerStore.getState();
    const meta = store.profileViewsMeta;
    if (!meta) {
        return;
    }
    store.setProfileViewsMeta({
        ...meta,
        received_locked_count: Math.max(0, meta.received_locked_count + delta),
    });
}

export async function probeProfileViewsFeature(): Promise<void> {
    const store = useStrangerStore.getState();
    try {
        const meta = await fetchProfileViewsMeta();
        store.setProfileViewsEnabled(true);
        store.setProfileViewsMeta(meta);
        store.setProfileViewsReceivedCount(meta.received_visible_count);
        // Deep-link / cold open of Views may have raced before meta arrived —
        // refresh list once we know the real count (or force empty → fetch).
        if (store.activeBottomTab === 'likes' && store.likesInboxTab === 'views') {
            void loadProfileViewsReceived();
        }
    } catch (err) {
        if (isProfileViewsFeatureDisabledError(err)) {
            store.setProfileViewsEnabled(false);
            store.setProfileViewsReceivedCount(0);
            if (store.likesInboxTab === 'views') {
                store.setLikesInboxTab('likes');
            }
            return;
        }
        // Network errors: keep optimistic enabled so cold-start hub still works.
    }
}

export async function loadProfileViewsReceived(_options?: { force?: boolean }): Promise<void> {
    const store = useStrangerStore.getState();
    if (!store.profileViewsEnabled) {
        return;
    }
    if (store.profileViewsListLoading) {
        return;
    }
    // Unlike Likes, bootstrap does not hydrate profile_views.received_count
    // (optional WS slice). Never skip the HTTP list on count===0 — deep links
    // from ProfileViewed would otherwise flash an empty state forever.
    store.setProfileViewsListLoading(true);
    try {
        const data = await fetchProfileViewsReceived();
        store.setProfileViewsEnabled(true);
        store.setProfileViewsList(data.items);
        store.setProfileViewsMeta({
            unlock_coins: data.unlock_coins,
            received_visible_count: data.items.length,
            received_locked_count: data.items.filter((i) => !i.unlocked).length,
        });
        store.setProfileViewsReceivedCount(data.items.length);
    } catch (err) {
        if (isProfileViewsFeatureDisabledError(err)) {
            store.setProfileViewsEnabled(false);
            store.setProfileViewsList([]);
            store.setProfileViewsReceivedCount(0);
            handleFeatureDisabled(err);
            return;
        }
        store.showToast(err instanceof Error ? err.message : 'خطا در بارگذاری بازدیدها', 'error');
    } finally {
        store.setProfileViewsListLoading(false);
    }
}

export function promptUnlockProfileView(item: ProfileViewReceivedItem): void {
    const store = useStrangerStore.getState();
    const unlockCoins = store.profileViewsMeta?.unlock_coins ?? 0;
    store.setUnlockProfileViewConfirm({
        profileViewId: item.profile_view_id,
        unlockCoins,
        displayName: item.profile.display_name || 'کاربر',
    });
}

export function closeUnlockProfileViewConfirm(): void {
    useStrangerStore.getState().setUnlockProfileViewConfirm(null);
}

export async function confirmUnlockProfileView(): Promise<void> {
    const store = useStrangerStore.getState();
    const confirm = store.unlockProfileViewConfirm;
    if (!confirm) {
        return;
    }
    store.setUnlockProfileViewConfirm(null);
    await unlockProfileViewItem(confirm.profileViewId);
}

export async function unlockProfileViewItem(profileViewId: number): Promise<void> {
    const store = useStrangerStore.getState();
    if (store.profileViewUnlockBusyId === profileViewId) {
        return;
    }
    store.setProfileViewUnlockBusyId(profileViewId);
    try {
        const result = await unlockProfileView(profileViewId);
        const wasLocked = store.profileViewsList.some(
            (row) => row.profile_view_id === profileViewId && !row.unlocked,
        );

        if (result.item.has_direct_chat && result.item.chat_session_id) {
            store.setProfileViewsList(
                store.profileViewsList.filter((row) => row.profile_view_id !== profileViewId),
            );
            const nextVisible = Math.max(0, store.profileViewsReceivedCount - 1);
            store.setProfileViewsReceivedCount(nextVisible);
            const meta = store.profileViewsMeta;
            if (meta) {
                store.setProfileViewsMeta({
                    ...meta,
                    received_visible_count: nextVisible,
                    received_locked_count: wasLocked
                        ? Math.max(0, meta.received_locked_count - 1)
                        : meta.received_locked_count,
                });
            }
        } else {
            store.setProfileViewsList(
                store.profileViewsList.map((row) => (
                    row.profile_view_id === profileViewId ? result.item : row
                )),
            );
            if (wasLocked) {
                patchProfileViewsLockedCount(-1);
            }
        }
        store.showToast('پروفایل باز شد.', 'success');

        if (result.item.has_direct_chat && result.item.chat_session_id) {
            store.setAlreadyChattingDialog({
                userId: result.item.profile.user_id ?? 0,
                chatSessionId: result.item.chat_session_id,
                displayName: result.item.profile.display_name,
                avatarUrl: result.item.profile.avatar_url,
            });
            return;
        }
    } catch (err) {
        if (isProfileViewsFeatureDisabledError(err)) {
            store.setProfileViewsEnabled(false);
            handleFeatureDisabled(err);
            return;
        }
        if (isPlanGateError(err)) {
            handlePlanGate(err);
            return;
        }
        store.showToast(err instanceof Error ? err.message : 'خطا در باز کردن بازدید', 'error');
    } finally {
        store.setProfileViewUnlockBusyId(null);
    }
}

export function handleProfileViewCardTap(item: ProfileViewReceivedItem): void {
    if (!item.unlocked) {
        promptUnlockProfileView(item);
        return;
    }
    if (item.has_direct_chat && item.chat_session_id) {
        useStrangerStore.getState().setAlreadyChattingDialog({
            userId: item.profile.user_id ?? 0,
            chatSessionId: item.chat_session_id,
            displayName: item.profile.display_name,
            avatarUrl: item.profile.avatar_url,
        });
        return;
    }
    const userId = item.profile.user_id;
    if (userId) {
        void openProfile(userId, { seed: item.profile });
    }
}

export function bumpProfileViewsReceivedCount(delta = 1): void {
    const store = useStrangerStore.getState();
    if (!store.profileViewsEnabled) {
        return;
    }
    const nextVisible = Math.max(0, store.profileViewsReceivedCount + delta);
    store.setProfileViewsReceivedCount(nextVisible);
    const meta = store.profileViewsMeta;
    if (meta) {
        store.setProfileViewsMeta({
            ...meta,
            received_visible_count: nextVisible,
            received_locked_count: delta > 0
                ? Math.max(0, meta.received_locked_count + delta)
                : meta.received_locked_count,
        });
    } else if (delta > 0) {
        store.setProfileViewsMeta({
            unlock_coins: 0,
            received_visible_count: nextVisible,
            received_locked_count: delta,
        });
    }
}

/**
 * Record a single-profile view (Core 6.9.0). Fire-and-forget; never blocks UI.
 * Call only from dedicated single-profile open — not list cards.
 */
export function maybeRecordProfileView(viewedUserId: number): void {
    if (!Number.isFinite(viewedUserId) || viewedUserId <= 0) {
        return;
    }
    const store = useStrangerStore.getState();
    if (!store.profileViewsEnabled) {
        return;
    }
    if (!requirePrimaryFaceReady()) {
        return;
    }
    const ownId = store.cachedProfile?.user_id;
    if (ownId != null && ownId === viewedUserId) {
        return;
    }

    void recordProfileView(viewedUserId).catch((err) => {
        if (isProfileViewsFeatureDisabledError(err)) {
            useStrangerStore.getState().setProfileViewsEnabled(false);
        }
        // Silent otherwise — recording must not disrupt profile UX.
    });
}

export function setLikesInboxTabAndLoad(tab: LikesInboxTab): void {
    const store = useStrangerStore.getState();
    if (tab === 'views' && !store.profileViewsEnabled) {
        return;
    }
    if (tab === 'likes' && !store.likesEnabled && store.profileViewsEnabled) {
        store.setLikesInboxTab('views');
        void loadProfileViewsReceived();
        return;
    }
    store.setLikesInboxTab(tab);
    if (tab === 'views') {
        void loadProfileViewsReceived();
    } else {
        void import('./likesController').then((m) => {
            void m.loadLikesReceived();
        });
    }
}
