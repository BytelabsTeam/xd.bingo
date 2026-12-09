import { SafeAreaTop } from '@/components/layout/SafeAreaTop';
import { DebugPanel } from '@/components/layout/DebugPanel';
import { TelegramGateScreen } from '@/components/layout/TelegramGateScreen';
import { Toast } from '@/components/layout/Toast';
import { BottomNav } from '@/components/ui/BottomNav';
import { initStrangerApp, retryStrangerBootstrap } from '@/features/stranger/controllers/bootstrapController';
import { isSubScreen, wireBackButton } from '@/features/stranger/controllers/navigationController';
import {
    applyBrutalShellChrome,
    BRUTAL_PAGE_BG,
    resolveBrutalShellColor,
} from '@/features/stranger/helpers/brutalTheme';
import { wireDiscoveryResumePersistence } from '@/features/stranger/helpers/gridDiscoveryScroll';
import { BoostEffectOverlay } from './components/BoostEffectOverlay';
import { PlanGateModal } from './components/modals/PlanGateModal';
import { resolveTelegramWebApp } from '@/platform/telegram/mockTelegramWebApp';
import { useTelegramWebApp } from '@/platform/telegram/TelegramWebAppProvider';
import { lazy, Suspense, useCallback, useEffect } from 'react';
import { useStrangerStore } from './state/strangerStore';
import { LoadingScreen } from './screens/LoadingScreen';
import { ServerDownScreen } from './screens/ServerDownScreen';
// Bottom-nav tabs + the single profile page are eager so switching is instant
// and each screen's own skeleton loader handles its data (no chunk-load delay,
// no black screen on first tap).
import { DiscoverScreen } from './screens/DiscoverScreen';
import { SparklesScreen } from './screens/SparklesScreen';
// GamesScreen kept but unwired — Member Search (2.28) replaced the games tab.
// import { GamesScreen } from './screens/GamesScreen';
import { LikesScreen } from './screens/LikesScreen';
import { TagPairMatchScreen } from './screens/TagPairMatchScreen';
import { MyProfileHubScreen } from './screens/MyProfileHubScreen';
import { ProfileScreen } from './screens/ProfileScreen';

const DirectMessageModal = lazy(() =>
    import('./components/modals/DirectMessageModal').then((m) => ({ default: m.DirectMessageModal })),
);
const GenderModal = lazy(() =>
    import('./components/modals/GenderModal').then((m) => ({ default: m.GenderModal })),
);
const IncompleteProfileModal = lazy(() =>
    import('./components/modals/IncompleteProfileModal').then((m) => ({ default: m.IncompleteProfileModal })),
);
const ProfileCompletionNudgeModal = lazy(() =>
    import('./components/modals/ProfileCompletionNudgeModal').then((m) => ({ default: m.ProfileCompletionNudgeModal })),
);
const ProfileCompleteCelebration = lazy(() =>
    import('./components/modals/ProfileCompleteCelebration').then((m) => ({ default: m.ProfileCompleteCelebration })),
);
const LikeIntroModal = lazy(() =>
    import('./components/modals/LikeIntroModal').then((m) => ({ default: m.LikeIntroModal })),
);
const RandomSearchConfirmModal = lazy(() =>
    import('./components/modals/RandomSearchConfirmModal').then((m) => ({ default: m.RandomSearchConfirmModal })),
);
const RandomSearchModeModal = lazy(() =>
    import('./components/modals/RandomSearchModeModal').then((m) => ({ default: m.RandomSearchModeModal })),
);
const FullRestartConfirmModal = lazy(() =>
    import('./components/modals/FullRestartConfirmModal').then((m) => ({ default: m.FullRestartConfirmModal })),
);
const AlreadyChattingDialog = lazy(() =>
    import('./components/modals/AlreadyChattingDialog').then((m) => ({ default: m.AlreadyChattingDialog })),
);
const MatchCelebrationBanner = lazy(() =>
    import('./components/modals/MatchCelebrationBanner').then((m) => ({ default: m.MatchCelebrationBanner })),
);
const LikeNotificationToast = lazy(() =>
    import('./components/LikeNotificationToast').then((m) => ({ default: m.LikeNotificationToast })),
);
const BlockedUsersScreen = lazy(() =>
    import('./screens/BlockedUsersScreen').then((m) => ({ default: m.BlockedUsersScreen })),
);
const EditProfileScreen = lazy(() =>
    import('./screens/EditProfileScreen').then((m) => ({ default: m.EditProfileScreen })),
);
const OwnTagsWizardScreen = lazy(() =>
    import('./screens/OwnTagsWizardScreen').then((m) => ({ default: m.OwnTagsWizardScreen })),
);
const DesiredTagsScreen = lazy(() =>
    import('./screens/DesiredTagsScreen').then((m) => ({ default: m.DesiredTagsScreen })),
);
const PlansScreen = lazy(() =>
    import('./screens/PlansScreen').then((m) => ({ default: m.PlansScreen })),
);
const PaymentResultScreen = lazy(() =>
    import('./screens/PaymentResultScreen').then((m) => ({ default: m.PaymentResultScreen })),
);
const ReferralScreen = lazy(() =>
    import('./screens/ReferralScreen').then((m) => ({ default: m.ReferralScreen })),
);
const BoostScreen = lazy(() =>
    import('./screens/BoostScreen').then((m) => ({ default: m.BoostScreen })),
);
const SettingsScreen = lazy(() =>
    import('./screens/SettingsScreen').then((m) => ({ default: m.SettingsScreen })),
);
const DeleteAccountWizardScreen = lazy(() =>
    import('./screens/DeleteAccountWizardScreen').then((m) => ({ default: m.DeleteAccountWizardScreen })),
);
const FaqScreen = lazy(() =>
    import('./screens/FaqScreen').then((m) => ({ default: m.FaqScreen })),
);
const PrivacyPolicyScreen = lazy(() =>
    import('./screens/PrivacyPolicyScreen').then((m) => ({ default: m.PrivacyPolicyScreen })),
);

function MainTabContent() {
    const activeBottomTab = useStrangerStore((s) => s.activeBottomTab);

    // Keep tabs mounted so discovery list/card position survives tab switches.
    return (
        <>
            <div hidden={activeBottomTab !== 'tag-pair-match'} aria-hidden={activeBottomTab !== 'tag-pair-match'}>
                <TagPairMatchScreen />
            </div>
            <div hidden={activeBottomTab !== 'discover'} aria-hidden={activeBottomTab !== 'discover'}>
                <DiscoverScreen />
            </div>
            <div hidden={activeBottomTab !== 'likes'} aria-hidden={activeBottomTab !== 'likes'}>
                <LikesScreen />
            </div>
            {/* Daily AI Match (sparkles) kept only for legacy deep links; hidden from BottomNav. */}
            <div hidden={activeBottomTab !== 'sparkles'} aria-hidden={activeBottomTab !== 'sparkles'}>
                <SparklesScreen />
            </div>
            <div hidden={activeBottomTab !== 'profile'} aria-hidden={activeBottomTab !== 'profile'}>
                <MyProfileHubScreen />
            </div>
        </>
    );
}

function ScreenContent() {
    const currentScreen = useStrangerStore((s) => s.currentScreen);

    if (currentScreen === 'loading') {
        return <LoadingScreen />;
    }

    // Keep main tabs mounted under sub-screens (profile, wallet, …) so list/card
    // UI state survives back navigation without a full remount.
    const showMainTabs = currentScreen === 'users';

    return (
        <Suspense fallback={null}>
            {currentScreen === 'profile' ? <ProfileScreen /> : null}
            {currentScreen === 'edit' ? <EditProfileScreen /> : null}
            {currentScreen === 'own-tags' ? <OwnTagsWizardScreen /> : null}
            {currentScreen === 'desired-tags' ? <DesiredTagsScreen /> : null}
            {currentScreen === 'referral' ? <ReferralScreen /> : null}
            {currentScreen === 'boost' ? <BoostScreen /> : null}
            {currentScreen === 'plans' ? <PlansScreen /> : null}
            {currentScreen === 'payment-result' ? <PaymentResultScreen /> : null}
            {currentScreen === 'blocked' ? <BlockedUsersScreen /> : null}
            {currentScreen === 'settings' ? <SettingsScreen /> : null}
            {currentScreen === 'delete-account' ? <DeleteAccountWizardScreen /> : null}
            {currentScreen === 'faq' ? <FaqScreen /> : null}
            {currentScreen === 'privacy' ? <PrivacyPolicyScreen /> : null}
            <div hidden={!showMainTabs} aria-hidden={!showMainTabs}>
                <MainTabContent />
            </div>
        </Suspense>
    );
}

export function StrangerChatPage() {
    const currentScreen = useStrangerStore((s) => s.currentScreen);
    const activeBottomTab = useStrangerStore((s) => s.activeBottomTab);
    const coreUnavailable = useStrangerStore((s) => s.coreUnavailable);
    const telegramAuthBlocked = useStrangerStore((s) => s.telegramAuthBlocked);
    const coreRetrying = useStrangerStore((s) => s.coreRetrying);
    const { startParam } = useTelegramWebApp();
    const showBottomNav =
        !isSubScreen() && currentScreen !== 'loading' && !coreUnavailable && !telegramAuthBlocked;

    const handleServerDownRetry = useCallback(() => {
        void retryStrangerBootstrap(startParam);
    }, [startParam]);

    // Brutal hub tabs + profile detail / edit are full-bleed.
    const hideSafeZone =
        currentScreen === 'profile'
        || currentScreen === 'edit'
        || currentScreen === 'own-tags'
        || currentScreen === 'desired-tags'
        || currentScreen === 'plans'
        || currentScreen === 'referral'
        || currentScreen === 'boost'
        || currentScreen === 'settings'
        || currentScreen === 'delete-account'
        || currentScreen === 'faq'
        || (currentScreen === 'users' &&
            (activeBottomTab === 'discover'
                || activeBottomTab === 'tag-pair-match'
                || activeBottomTab === 'profile'
                || activeBottomTab === 'likes'
));

    useEffect(() => {
        const wa = resolveTelegramWebApp();
        const apply = () => {
            applyBrutalShellChrome(
                resolveBrutalShellColor(activeBottomTab, currentScreen),
                wa,
            );
        };
        apply();
        // Re-apply after Telegram themeChanged so chrome stays on the page color.
        wa.onEvent?.('themeChanged', apply);
        return () => {
            wa.offEvent?.('themeChanged', apply);
        };
    }, [activeBottomTab, currentScreen]);

    useEffect(() => {
        return () => {
            // Leave shell on a neutral brutal default (do not restore Telegram navy).
            applyBrutalShellChrome(BRUTAL_PAGE_BG.discover, resolveTelegramWebApp());
        };
    }, []);

    useEffect(() => {
        const cleanupBack = wireBackButton();
        const cleanupResume = wireDiscoveryResumePersistence();
        initStrangerApp(startParam).catch(() => {});
        return () => {
            cleanupBack();
            cleanupResume();
        };
    }, [startParam]);

    // Keep the Telegram BackButton reconciled with the current screen. This is the
    // single source of truth for its visibility: when we arrive here from the chat
    // thread (e.g. tapping the partner's avatar opens their profile), the thread
    // page's own unmount hides the BackButton *after* the profile screen was set,
    // leaving only the native close. Re-asserting it here restores "back" so the
    // user can return to the profile/home instead of being forced to close.
    useEffect(() => {
        const wa = resolveTelegramWebApp();
        if (isSubScreen()) {
            wa.BackButton.show();
        } else {
            wa.BackButton.hide();
        }
    }, [currentScreen]);

    return (
        <>
            {!hideSafeZone && <SafeAreaTop />}
            <div className={`app-shell${showBottomNav ? ' app-shell--with-nav' : ''}${hideSafeZone ? ' app-shell--full-bleed' : ''}`}>
                <div className="app-shell__content app">
                    {telegramAuthBlocked ? (
                        <TelegramGateScreen onRetry={handleServerDownRetry} retrying={coreRetrying} />
                    ) : coreUnavailable ? (
                        <ServerDownScreen onRetry={handleServerDownRetry} />
                    ) : (
                        <ScreenContent />
                    )}
                </div>
            </div>

            <BottomNav hidden={!showBottomNav} />

            <Suspense fallback={null}>
                <GenderModal />
                <RandomSearchModeModal />
                <RandomSearchConfirmModal />
                <IncompleteProfileModal />
                <ProfileCompletionNudgeModal />
                <ProfileCompleteCelebration />
                <LikeIntroModal />
                <DirectMessageModal />
                <FullRestartConfirmModal />
                <AlreadyChattingDialog />
                <MatchCelebrationBanner />
                <LikeNotificationToast />
            </Suspense>

            <PlanGateModal />
            <BoostEffectOverlay />

            <Toast />
            <DebugPanel />
        </>
    );
}
