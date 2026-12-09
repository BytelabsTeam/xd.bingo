import { shouldBlockOnAuthFailure } from '@/platform/telegram/initData';
import {
    fetchBootstrap,
    mergeUserProfiles,
} from '@/platform/api/coreMappers';
import { ApiError, ensureAuthenticated, getAuthToken } from '@/platform/api/client';
import { notifyBotSessionOpen } from '@/platform/api/sessionOpen';
import { syncGeoWithTelegram } from '@/platform/geo/geoSync';
import { isCoreUnavailableError } from '@/platform/errors/coreAvailability';
import { logDebug } from '@/platform/debug/debugLog';
import { chatThreadPath, routes } from '@/platform/api/endpoints';
import { navigateTo } from '@/platform/navigation';
import {
    clearPostOnboardingHandoff,
    clearProfileHandoff,
    clearTagRestartCompleteHandoff,
    isTagRestartCompleteHandoff,
    readProfileHandoff,
} from '@/platform/lib/profileCache';
import { getTelegramViewerId } from '@/platform/lib/viewerId';
import { completeSplashWork, hideXdSplash, setSplashProgress } from '@/platform/splash';
import { useStrangerStore } from '../state/strangerStore';
import { openEditProfile } from './editProfileController';
import { maybeShowPrimaryFaceRequiredModal } from './primaryFaceController';
import { openMyProfile } from './profileController';
import {
    applyShellPathFromLocation,
    pauseUrlSync,
    resumeUrlSync,
    showScreen,
    switchBottomTab,
} from './navigationController';
import { hydrateAiMatchFromCache } from '@/features/stranger/api/aiMatchApi';
import { openProfile } from './profileController';
import { beginRandomSearchEntryFlow } from './randomSearchController';
import { openPaymentResult, openPlans } from './plansController';
import { isReferralStartParam, openReferral, tryGraceApplyFromStartParam } from './referralController';
import { startChatRealtime } from '@/features/chat/ChatRealtimeBootstrap';
import type { RealtimeConfig } from '@/features/chat/types';
import { getPendingPayment } from '../data/paymentSession';
import { assertOnboardingCompleted, isOnboardingIncompleteError } from './onboardingGate';
import { consumePendingLikesScreen, openLikesScreen, probeLikesFeature } from './likesController';
import {
    consumePendingProfileViewsScreen,
    openProfileViewsScreen,
    probeProfileViewsFeature,
} from './profileViewsController';
import { maybeShowProfileCompletionNudge } from './profileCompletionNudgeController';
import { ensureRealtime } from '@/features/chat/controllers/realtimeController';
import { waitUntilMemberRpcReady } from '@/features/chat/realtime/memberRpcReady';

export { assertOnboardingCompleted, isOnboardingIncompleteError } from './onboardingGate';

export async function handleStartParam(startParam: string): Promise<void> {
    if (!startParam) {
        return;
    }

    // Legacy chat-request deep links → likes inbox (chat requests removed from Mini App).
    if (startParam.startsWith('request-') || startParam === 'likes' || startParam === 'requests') {
        openLikesScreen();
        return;
    }

    if (startParam === 'views' || startParam === 'profile-views') {
        openProfileViewsScreen();
        return;
    }

    if (startParam.startsWith('chat-')) {
        const sessionId = parseInt(startParam.slice('chat-'.length), 10);
        if (Number.isFinite(sessionId) && sessionId > 0) {
            navigateTo(chatThreadPath(sessionId));
        }
        return;
    }

    if (startParam.startsWith('profile-')) {
        const userId = parseInt(startParam.slice('profile-'.length), 10);
        if (Number.isFinite(userId)) {
            await openProfile(userId);
        }
        return;
    }

    if (startParam === 'edit') {
        await openEditProfile();
        return;
    }

    if (startParam === 'random') {
        beginRandomSearchEntryFlow();
        return;
    }

    if (startParam === 'wallet' || startParam === 'plans') {
        openPlans();
        return;
    }

    if (startParam === 'referral' || isReferralStartParam(startParam)) {
        await openReferral();
        return;
    }

    if (startParam === 'sparkles') {
        switchBottomTab('sparkles');
    }
}

export async function refreshBootstrapState(): Promise<void> {
    const data = await fetchBootstrap();
    const store = useStrangerStore.getState();
    const mergedProfile = mergeUserProfiles(store.cachedProfile, data.profile ?? null);
    store.applyBootstrap({
        ...data,
        profile: mergedProfile ?? data.profile,
        profile_complete: mergedProfile?.is_complete ?? data.profile_complete,
    });
    store.setHomeNoticeFromBootstrap(data);
}

let strangerAppBootstrapped = false;

export async function bootstrapApp(
    startParam: string,
    options?: { preserveScreen?: boolean },
): Promise<RealtimeConfig | undefined> {
    const store = useStrangerStore.getState();
    const viewerId = getTelegramViewerId();
    const handoff = viewerId ? readProfileHandoff(viewerId) : null;

    logDebug('info', 'bootstrap', 'bootstrapApp started', { startParam, viewerId: viewerId ?? null });

    if (handoff?.user_id) {
        store.setCachedProfile(handoff);
    }

    // Gate + cold-start via parallel WS bootstrap slices (contract 5.0.0+).
    // Discovery list is not part of splash — it loads when the Explore tab opens.
    const gate = await assertOnboardingCompleted();
    const data = gate.bootstrap;
    void hydrateAiMatchFromCache();

    logDebug('info', 'bootstrap', 'fetchBootstrap completed', {
        profile_complete: data.profile_complete,
        is_beta: data.is_beta,
        in_queue: data.in_queue,
        likes_received_count: data.likes_received_count,
    });

    const mergedProfile = mergeUserProfiles(handoff, data.profile ?? null);
    store.applyBootstrap({
        ...data,
        profile: mergedProfile ?? data.profile,
        profile_complete: mergedProfile?.is_complete ?? data.profile_complete,
    });
    void probeLikesFeature();
    void probeProfileViewsFeature();

    if (viewerId) {
        clearProfileHandoff(viewerId);
    }

    // Explore is not the landing tab — do not block splash on discovery/list.
    // DiscoverScreen loads page 1 when the user opens that tab.
    if (!options?.preserveScreen) {
        showScreen('users');
    }

    logDebug('info', 'bootstrap', 'bootstrapApp finished', {
        screen: useStrangerStore.getState().currentScreen,
        usersCount: useStrangerStore.getState().users.length,
    });

    const cachedProfile = useStrangerStore.getState().cachedProfile;
    if (
        cachedProfile
        && !cachedProfile.has_gender_selected
        && startParam !== 'edit'
        && startParam !== 'random'
        && startParam !== 'wallet'
        && startParam !== 'referral'
        && !isReferralStartParam(startParam)
        && startParam !== 'sparkles'
    ) {
        store.openGenderModal();
    }

    maybeShowPrimaryFaceRequiredModal({ skipIfEdit: startParam === 'edit' });

    await handleStartParam(startParam);

    // Resume a coin purchase the user just completed at the payment gateway:
    // the pending payment id was persisted before redirecting, so poll its
    // status and show the result screen. Takes precedence over the default
    // screen set above.
    const pendingPayment = getPendingPayment();
    if (pendingPayment) {
        openPaymentResult(pendingPayment.paymentId);
        return gate.realtime;
    }

    // Deferred profile open handed off from the chat thread header.
    const pendingProfile = sessionStorage.getItem('nahsenas_pending_profile');
    if (pendingProfile) {
        sessionStorage.removeItem('nahsenas_pending_profile');
        const pid = parseInt(pendingProfile, 10);
        if (Number.isFinite(pid) && pid > 0) {
            await openProfile(pid).catch(() => undefined);
        }
    }

    await handleTagRestartCompleteHandoff();

    // Chat-inbox hub / toast may have asked for Likes before this shell remounted.
    // bootstrapApp resets to Discovery (`users`); restore Likes tab when nothing else won.
    if (consumePendingProfileViewsScreen()) {
        const screen = useStrangerStore.getState().currentScreen;
        if (screen === 'users' || screen === 'likes') {
            useStrangerStore.getState().setLikesInboxTab('views');
            switchBottomTab('likes');
        }
    } else if (consumePendingLikesScreen()) {
        const screen = useStrangerStore.getState().currentScreen;
        if (screen === 'users' || screen === 'likes') {
            switchBottomTab('likes');
        }
    }

    // Contract 11.0.0: prompt incomplete members (v2 enrichment badge) up to 3 times.
    maybeShowProfileCompletionNudge();

    // Deep-link / refresh: honor `/miniapp/profile`, `/miniapp/wallet`, … when
    // startParam / pending handoffs did not already open a specific screen.
    const afterHandoffs = useStrangerStore.getState().currentScreen;
    if (afterHandoffs === 'users' && !startParam) {
        await applyShellPathFromLocation();
    }

    return gate.realtime;
}

async function handleTagRestartCompleteHandoff(): Promise<void> {
    if (!isTagRestartCompleteHandoff()) {
        return;
    }

    clearTagRestartCompleteHandoff();
    const store = useStrangerStore.getState();

    try {
        await refreshBootstrapState();
    } catch {
        // Best-effort — open profile with cached data if refresh fails.
    }

    await openMyProfile().catch(() => undefined);
    store.showToast('آنبوردینگ مجدد با موفقیت انجام شد.', 'success');
}

type StrangerStoreState = ReturnType<typeof useStrangerStore.getState>;

/** The whole data load a fresh session needs before the app is usable. */
async function attemptBootstrap(startParam: string): Promise<void> {
    logDebug('info', 'bootstrap', 'attemptBootstrap started', { startParam });

    setSplashProgress(2);
    // Auth + Echo before any WS RPC (e.g. referral grace apply). Gate re-runs these idempotently.
    await ensureAuthenticated();
    notifyBotSessionOpen();
    completeSplashWork('auth');
    const ok = await ensureRealtime({});
    if (!ok) {
        throw new ApiError('اتصال به سرور برقرار نشد.', 503, { code: 'realtime.not_connected' });
    }
    completeSplashWork('realtime');
    await waitUntilMemberRpcReady();
    completeSplashWork('rpc_ready');
    // Contract 11.2.0 — PUT/DELETE geo/me via client-member-rpc after channel ready.
    void syncGeoWithTelegram({ forceRefresh: true }).catch(() => undefined);

    await tryGraceApplyFromStartParam(startParam);
    // Gate loads bootstrap slices; startChatRealtime is idempotent.
    const realtimeConfig = await bootstrapApp(startParam);

    strangerAppBootstrapped = true;
    startChatRealtime({ realtimeConfig, loadInboxOnConnect: false });
    clearPostOnboardingHandoff();
}

/**
 * Turns a bootstrap failure into the right UI state. Precedence matters:
 * the onboarding gate (409) redirects, an unreachable Core takes over the whole
 * screen with the server-down gate, an un-verifiable Telegram identity blocks,
 * and anything else falls back to a toast over an empty (but navigable) app.
 */
function handleBootstrapFailure(err: unknown, store: StrangerStoreState): void {
    if (isOnboardingIncompleteError(err)) {
        logDebug('warn', 'bootstrap', 'Redirecting to onboarding gate', { err: String(err) });
        window.location.assign(routes.aiOnboarding);
        return;
    }

    // Core/backend is down or unreachable (5xx / network) — never drop the user
    // into an empty mini-app full of failed requests. Show a single, honest,
    // user-friendly gate instead and let them retry.
    if (isCoreUnavailableError(err)) {
        logDebug('error', 'bootstrap', 'Core unavailable — showing server-down gate', { err: String(err) });
        store.setCoreUnavailable(true);
        showScreen('loading');
        return;
    }

    const message = err instanceof Error ? err.message : 'خطا در بارگذاری';

    if (shouldBlockOnAuthFailure()) {
        logDebug('error', 'bootstrap', 'Telegram auth blocked', { message });
        store.setTelegramAuthBlocked(true, message);
        showScreen('loading');
        return;
    }

    logDebug('error', 'bootstrap', 'Bootstrap failed — toast fallback', { message, err: String(err) });

    if (!getAuthToken() && window.__MINIAPP_CONFIG__?.telegramMock) {
        store.showToast('برای تعویض اکانت لوکال از دکمه Acc استفاده کنید (یا ?dev_tg= / ?dev_core=).', 'info');
    } else {
        store.showToast(message, 'error');
    }
    showScreen('users');
}

export async function initStrangerApp(startParam: string): Promise<void> {
    const store = useStrangerStore.getState();
    store.setTelegramAuthBlocked(false);
    store.setCoreUnavailable(false);

    if (strangerAppBootstrapped) {
        hideXdSplash();
        if (consumePendingProfileViewsScreen()) {
            useStrangerStore.getState().setLikesInboxTab('views');
            switchBottomTab('likes');
        } else if (consumePendingLikesScreen()) {
            switchBottomTab('likes');
        }
        void handleTagRestartCompleteHandoff();
        return;
    }

    pauseUrlSync();
    try {
        await attemptBootstrap(startParam);
    } catch (err) {
        handleBootstrapFailure(err, store);
    } finally {
        resumeUrlSync();
        // Bootstrap settled (success, handled error, auth-block, or server-down) — reveal the app.
        hideXdSplash();
    }
}

/** Re-runs the initial bootstrap from the server-down gate's "try again" button. */
export async function retryStrangerBootstrap(startParam: string): Promise<void> {
    const store = useStrangerStore.getState();
    if (store.coreRetrying) {
        return;
    }

    store.setCoreRetrying(true);
    try {
        await attemptBootstrap(startParam);
        // Success: bootstrapApp has already routed to the right screen.
        store.setCoreUnavailable(false);
    } catch (err) {
        handleBootstrapFailure(err, store);
    } finally {
        store.setCoreRetrying(false);
    }
}
