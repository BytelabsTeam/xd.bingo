import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const ensureAuthenticated = vi.hoisted(() => vi.fn(async () => undefined));
const ensureRealtime = vi.hoisted(() => vi.fn(async () => true));
const waitUntilMemberRpcReady = vi.hoisted(() => vi.fn(async () => undefined));
const tryGraceApplyFromStartParam = vi.hoisted(() => vi.fn(async () => undefined));
const assertOnboardingCompleted = vi.hoisted(() => vi.fn(async () => ({
    bootstrap: {
        subscription: null,
        entitlements: {},
        remaining_quotas: {},
        profile_complete: true,
        in_queue: false,
        pending_incoming_requests: 0,
        waiting_requests_count: 0,
    },
    realtime: { user_channel: 'private-user.1' },
})));
const loadUsersPage = vi.hoisted(() => vi.fn(async () => undefined));
const startChatRealtime = vi.hoisted(() => vi.fn());
const hideXdSplash = vi.hoisted(() => vi.fn());
const setSplashProgress = vi.hoisted(() => vi.fn());
const completeSplashWork = vi.hoisted(() => vi.fn());
const getTelegramViewerId = vi.hoisted(() => vi.fn(() => null));
const callOrder = vi.hoisted(() => [] as string[]);

vi.mock('@/platform/api/client', () => ({
    ApiError: class ApiError extends Error {
        constructor(message: string, public readonly status: number, public readonly data?: unknown) {
            super(message);
            this.name = 'ApiError';
        }
    },
    ensureAuthenticated: (...args: unknown[]) => {
        callOrder.push('ensureAuthenticated');
        return ensureAuthenticated(...args);
    },
    getAuthToken: () => '',
}));

vi.mock('@/platform/api/sessionOpen', () => ({
    notifyBotSessionOpen: vi.fn(),
}));

vi.mock('@/features/chat/controllers/realtimeController', () => ({
    ensureRealtime: (...args: unknown[]) => {
        callOrder.push('ensureRealtime');
        return ensureRealtime(...args);
    },
}));

vi.mock('@/features/chat/realtime/memberRpcReady', () => ({
    waitUntilMemberRpcReady: (...args: unknown[]) => {
        callOrder.push('waitUntilMemberRpcReady');
        return waitUntilMemberRpcReady(...args);
    },
}));

vi.mock('./referralController', () => ({
    tryGraceApplyFromStartParam: (...args: unknown[]) => {
        callOrder.push('tryGraceApplyFromStartParam');
        return tryGraceApplyFromStartParam(...args);
    },
    isReferralStartParam: () => false,
    openReferral: vi.fn(),
}));

vi.mock('./onboardingGate', () => ({
    assertOnboardingCompleted: (...args: unknown[]) => {
        callOrder.push('assertOnboardingCompleted');
        return assertOnboardingCompleted(...args);
    },
    isOnboardingIncompleteError: () => false,
}));

vi.mock('./usersController', () => ({
    loadUsersPage: (...args: unknown[]) => loadUsersPage(...args),
}));

vi.mock('@/features/chat/ChatRealtimeBootstrap', () => ({
    startChatRealtime: (...args: unknown[]) => startChatRealtime(...args),
}));

vi.mock('@/platform/splash', () => ({
    hideXdSplash: (...args: unknown[]) => hideXdSplash(...args),
    setSplashProgress: (...args: unknown[]) => {
        callOrder.push(`setSplashProgress:${String(args[0])}`);
        return setSplashProgress(...args);
    },
    completeSplashWork: (...args: unknown[]) => {
        callOrder.push(`completeSplashWork:${String(args[0])}`);
        return completeSplashWork(...args);
    },
}));

vi.mock('@/platform/lib/viewerId', () => ({
    getTelegramViewerId: () => getTelegramViewerId(),
}));

vi.mock('@/platform/lib/profileCache', () => ({
    clearPostOnboardingHandoff: vi.fn(),
    clearProfileHandoff: vi.fn(),
    clearTagRestartCompleteHandoff: vi.fn(),
    isTagRestartCompleteHandoff: () => false,
    readProfileHandoff: () => null,
}));

vi.mock('@/features/stranger/api/aiMatchApi', () => ({
    hydrateAiMatchFromCache: vi.fn(),
}));

vi.mock('./navigationController', () => ({
    showScreen: vi.fn(),
    switchBottomTab: vi.fn(),
    pauseUrlSync: vi.fn(),
    resumeUrlSync: vi.fn(),
    applyShellPathFromLocation: vi.fn(() => false),
}));

vi.mock('./editProfileController', () => ({ openEditProfile: vi.fn() }));
vi.mock('./profileController', () => ({
    openMyProfile: vi.fn(),
    openProfile: vi.fn(),
}));
vi.mock('./randomSearchController', () => ({ beginRandomSearchEntryFlow: vi.fn() }));
vi.mock('./plansController', () => ({
    openPaymentResult: vi.fn(),
    openPlans: vi.fn(),
}));
vi.mock('./likesController', () => ({
    openLikesScreen: vi.fn(),
    consumePendingLikesScreen: () => false,
}));
vi.mock('./profileCompletionNudgeController', () => ({
    maybeShowProfileCompletionNudge: vi.fn(),
}));
vi.mock('./primaryFaceController', () => ({
    maybeShowPrimaryFaceRequiredModal: vi.fn(),
}));
vi.mock('../data/paymentSession', () => ({ getPendingPayment: () => null }));
vi.mock('@/platform/telegram/initData', () => ({
    shouldBlockOnAuthFailure: () => false,
}));
vi.mock('@/platform/errors/coreAvailability', () => ({
    isCoreUnavailableError: () => false,
}));
vi.mock('@/platform/api/coreMappers', () => ({
    fetchBootstrap: vi.fn(),
    mergeUserProfiles: (_a: unknown, b: unknown) => b,
}));
vi.mock('@/platform/navigation', () => ({ navigateTo: vi.fn() }));
vi.mock('@/platform/debug/debugLog', () => ({ logDebug: vi.fn() }));
vi.mock('../state/strangerStore', () => {
    const state = {
        cachedProfile: null,
        currentScreen: 'users',
        users: [],
        applyBootstrap: vi.fn(),
        setCachedProfile: vi.fn(),
        setTelegramAuthBlocked: vi.fn(),
        setCoreUnavailable: vi.fn(),
        setCoreRetrying: vi.fn(),
        openGenderModal: vi.fn(),
        showToast: vi.fn(),
        setHomeNoticeFromBootstrap: vi.fn(),
        setLikesInboxTab: vi.fn(),
        setPrimaryFaceRequiredOpen: vi.fn(),
        primaryFaceReady: true,
        coreRetrying: false,
    };
    return {
        useStrangerStore: Object.assign(() => state, {
            getState: () => state,
        }),
    };
});

describe('initStrangerApp cold-start order', () => {
    beforeEach(() => {
        vi.stubGlobal('window', { __MINIAPP_CONFIG__: { telegramMock: false } });
        vi.resetModules();
        callOrder.length = 0;
        ensureAuthenticated.mockClear();
        ensureRealtime.mockClear();
        waitUntilMemberRpcReady.mockClear();
        tryGraceApplyFromStartParam.mockClear();
        assertOnboardingCompleted.mockClear();
        loadUsersPage.mockClear();
        startChatRealtime.mockClear();
        hideXdSplash.mockClear();
        setSplashProgress.mockClear();
        completeSplashWork.mockClear();
    });

    afterEach(() => {
        vi.clearAllMocks();
        vi.unstubAllGlobals();
    });

    it('brings up auth and Echo before referral grace apply and bootstrap gate', async () => {
        const { initStrangerApp } = await import('./bootstrapController');

        await initStrangerApp('ref-ABC');

        expect(callOrder.indexOf('ensureAuthenticated')).toBeLessThan(callOrder.indexOf('ensureRealtime'));
        expect(callOrder.indexOf('ensureRealtime')).toBeLessThan(callOrder.indexOf('waitUntilMemberRpcReady'));
        expect(callOrder.indexOf('waitUntilMemberRpcReady')).toBeLessThan(
            callOrder.indexOf('tryGraceApplyFromStartParam'),
        );
        expect(callOrder.indexOf('tryGraceApplyFromStartParam')).toBeLessThan(
            callOrder.indexOf('assertOnboardingCompleted'),
        );
        expect(tryGraceApplyFromStartParam).toHaveBeenCalledWith('ref-ABC');
        // Gate is mocked here — stage 3 is covered by onboardingGate tests.
        expect(callOrder.indexOf('completeSplashWork:auth')).toBeLessThan(
            callOrder.indexOf('completeSplashWork:realtime'),
        );
        expect(callOrder.indexOf('completeSplashWork:realtime')).toBeLessThan(
            callOrder.indexOf('completeSplashWork:rpc_ready'),
        );
        expect(callOrder.indexOf('completeSplashWork:rpc_ready')).toBeLessThan(
            callOrder.indexOf('assertOnboardingCompleted'),
        );
        expect(setSplashProgress).toHaveBeenCalledWith(2);
        expect(setSplashProgress).not.toHaveBeenCalledWith(4);
        expect(completeSplashWork).toHaveBeenCalledWith('auth');
        expect(completeSplashWork).toHaveBeenCalledWith('realtime');
        expect(completeSplashWork).toHaveBeenCalledWith('rpc_ready');
        expect(completeSplashWork).not.toHaveBeenCalledWith('discovery');
        expect(loadUsersPage).not.toHaveBeenCalled();
        expect(hideXdSplash).toHaveBeenCalled();
    });
});
