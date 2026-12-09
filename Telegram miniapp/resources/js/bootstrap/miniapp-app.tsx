import { createRoot } from 'react-dom/client';
import { BrowserRouter } from 'react-router-dom';
import { configureApiClient, syncDevAuthWithCurrentUser } from '@/platform/api/client';
import { handleFeatureDisabled } from '@/platform/errors/featureDisabled';
import { handleAccountDeleted } from '@/platform/errors/accountDeleted';
import { handlePartnerDeleted } from '@/platform/errors/partnerDeleted';
import { handlePlanGate } from '@/platform/errors/planGate';
import { handlePrimaryFaceRequired } from '@/platform/errors/primaryFaceRequired';
import { hideXdSplash } from '@/platform/splash';
import { TelegramWebAppProvider } from '@/platform/telegram/TelegramWebAppProvider';
import { getDevTelegramUserId, resolveTelegramWebApp } from '@/platform/telegram/mockTelegramWebApp';
import { useStrangerStore } from '@/features/stranger/state/strangerStore';
import App from '@/AppRoot';

configureApiClient({
    getInitData: () => resolveTelegramWebApp().initData,
    getDevUserId: getDevTelegramUserId,
    onDebug: (debug, message) => {
        useStrangerStore.getState().showDebugPanel(debug, message);
    },
    onPlanGate: handlePlanGate,
    onPrimaryFaceRequired: handlePrimaryFaceRequired,
    onFeatureDisabled: handleFeatureDisabled,
    onAccountDeleted: handleAccountDeleted,
    onPartnerDeleted: handlePartnerDeleted,
});

syncDevAuthWithCurrentUser();

const rootElement = document.getElementById('root');

if (rootElement) {
    createRoot(rootElement).render(
        <BrowserRouter>
            <TelegramWebAppProvider>
                <App />
            </TelegramWebAppProvider>
        </BrowserRouter>,
    );

    // The static splash is the single init loader for the stranger mini-app: it
    // stays up until bootstrap finishes (hidden from initStrangerApp) so there is
    // no second React loader and no flash. Other top-level routes manage their own
    // loading, so the splash is dismissed right away for them; a safety timeout
    // guarantees it never gets stuck.
    const SELF_LOADING_PREFIXES = [
        '/miniapp/chat',
        '/miniapp/support',
        '/miniapp/onboarding',
        '/miniapp/kyc-verify',
        '/miniapp/blue-tick-info',
        '/dev',
    ];
    if (SELF_LOADING_PREFIXES.some((p) => window.location.pathname.startsWith(p))) {
        hideXdSplash();
    }
    window.setTimeout(hideXdSplash, 8000);
}
