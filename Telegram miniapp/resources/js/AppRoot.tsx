import { lazy, Suspense, useEffect } from 'react';
import { Navigate, Route, Routes, useNavigate } from 'react-router-dom';
import { routes } from '@/platform/api/endpoints';
import { shellRoutePaths } from '@/platform/api/pageRoutes';
import { setNavigator } from '@/platform/navigation';
import { GeoLocationGate } from '@/platform/telegram/GeoLocationGate';
import { TelegramAuthGate } from '@/platform/telegram/TelegramAuthGate';
import { LocalAccountSwitcher } from '@/components/layout/LocalAccountSwitcher';
import { SocketStatusBanner } from '@/components/layout/SocketStatusBanner';
// import { BetaDebugDrawer } from '@/components/layout/BetaDebugDrawer';
import { ChatRealtimeBootstrap } from '@/features/chat/ChatRealtimeBootstrap';
import { LoadingScreen } from '@/features/stranger/screens/LoadingScreen';
import { StrangerChatPage } from '@/features/stranger/StrangerChatPage';
import { isTelegramMockMode } from '@/platform/telegram/mockTelegramWebApp';

const ChatInboxPage = lazy(() =>
    import('@/features/chat/ChatInboxPage').then((m) => ({ default: m.ChatInboxPage })),
);
const ChatThreadPage = lazy(() =>
    import('@/features/chat/ChatThreadPage').then((m) => ({ default: m.ChatThreadPage })),
);
const SupportChatPage = lazy(() =>
    import('@/features/chat/SupportChatPage').then((m) => ({ default: m.SupportChatPage })),
);
const OnboardingChatPage = lazy(() =>
    import('@/features/onboarding/OnboardingChatPage').then((m) => ({ default: m.OnboardingChatPage })),
);
const BlueTickInfoPage = lazy(() =>
    import('@/pages/BlueTickInfoPage').then((m) => ({ default: m.BlueTickInfoPage })),
);
const DevChatSimulatorPage = lazy(() =>
    import('@/pages/DevChatSimulatorPage').then((m) => ({ default: m.DevChatSimulatorPage })),
);
const KycVerifyPage = lazy(() =>
    import('@/pages/KycVerifyPage').then((m) => ({ default: m.KycVerifyPage })),
);
const ReportUserModal = lazy(() =>
    import('@/features/stranger/components/modals/ReportUserModal').then((m) => ({ default: m.ReportUserModal })),
);
const PrimaryFaceRequiredModal = lazy(() =>
    import('@/features/stranger/components/modals/PrimaryFaceRequiredModal').then((m) => ({
        default: m.PrimaryFaceRequiredModal,
    })),
);

function NavigatorBridge() {
    const navigate = useNavigate();
    useEffect(() => {
        setNavigator((to, options) => navigate(to, {
            replace: options?.replace,
            state: options?.state,
        }));
    }, [navigate]);
    return null;
}

function RouteFallback() {
    return <LoadingScreen />;
}

export default function App() {
    return (
        <>
            <NavigatorBridge />
            <SocketStatusBanner />
            {isTelegramMockMode() ? <LocalAccountSwitcher /> : null}
            {/* Above splash / auth gate so logs stay reachable when bootstrap hangs.
                Re-enable when gating (e.g. isBetaDebugEnabled / is_beta) is wired. */}
            {/* <BetaDebugDrawer /> */}
            <TelegramAuthGate>
                <GeoLocationGate>
                    <ChatRealtimeBootstrap />
                    <Suspense fallback={<RouteFallback />}>
                        <Routes>
                        {shellRoutePaths.map((path) => (
                            <Route key={path} path={path} element={<StrangerChatPage />} />
                        ))}
                        {/* Legacy Telegram deep links: /miniapp/stranger-chat/<startParam> */}
                        <Route path={`${routes.strangerChat}/:startScreen`} element={<StrangerChatPage />} />
                        <Route path={routes.chatThread} element={<ChatThreadPage />} />
                        <Route path={routes.supportChat} element={<SupportChatPage />} />
                        <Route path={routes.chatInbox} element={<ChatInboxPage />} />
                        <Route path={routes.aiOnboarding} element={<OnboardingChatPage />} />
                        <Route path={routes.kycVerify} element={<KycVerifyPage />} />
                        <Route path={routes.blueTickInfo} element={<BlueTickInfoPage />} />
                        <Route path={routes.devChatSimulator} element={<DevChatSimulatorPage />} />
                        <Route path="/miniapp/*" element={<Navigate to={routes.discover} replace />} />
                        <Route path="/dev/*" element={<Navigate to={routes.devChatSimulator} replace />} />
                        <Route path="*" element={<Navigate to={routes.discover} replace />} />
                        </Routes>
                    </Suspense>
                    <Suspense fallback={null}>
                        <ReportUserModal />
                        <PrimaryFaceRequiredModal />
                    </Suspense>
                </GeoLocationGate>
            </TelegramAuthGate>
        </>
    );
}
