import { fullRestartOnboarding } from '@/features/onboarding/controllers/onboardingController';
import { clearViewerListCaches } from '@/features/stranger/api/aiMatchApi';
import { ApiError } from '@/platform/api/client';
import { routes } from '@/platform/api/endpoints';
import { formatUserError } from '@/platform/errors/userError';
import { resolveTelegramWebApp } from '@/platform/telegram/mockTelegramWebApp';
import { getTelegramViewerId } from '@/platform/lib/viewerId';
import { useStrangerStore } from '../state/strangerStore';
import { refreshMyCachedProfile } from './profileController';

function envelopeCode(data: unknown): string | null {
    if (!data || typeof data !== 'object') {
        return null;
    }

    const code = (data as Record<string, unknown>).code;
    return typeof code === 'string' ? code : null;
}

export function promptFullRestart(): void {
    useStrangerStore.getState().setFullRestartConfirmOpen(true);
}

export function dismissFullRestartConfirm(): void {
    useStrangerStore.getState().setFullRestartConfirmOpen(false);
}

export async function confirmFullRestart(): Promise<void> {
    const store = useStrangerStore.getState();
    store.setFullRestartConfirmOpen(false);

    const webApp = resolveTelegramWebApp();
    const telegramUserId = getTelegramViewerId();

    try {
        await fullRestartOnboarding(webApp, telegramUserId);
        await clearViewerListCaches();
        store.setDiscoveryExpiresAt(null);
        // Hard reload so stranger/chat SPA state cannot leak into first-time onboarding.
        window.location.assign(routes.aiOnboarding);
    } catch (err) {
        if (err instanceof ApiError && (err.status === 403 || err.status === 422)) {
            await refreshMyCachedProfile().catch(() => undefined);
        }

        const code = err instanceof ApiError ? envelopeCode(err.data) : null;
        const message = code === 'onboarding.full_restart_forbidden'
            ? 'این امکان فقط برای کاربران بتا یا ادمین فعال است.'
            : code === 'onboarding.forced_reonboarding_not_completed'
                ? 'ابتدا آنبوردینگ فعلی را کامل کنید.'
                : formatUserError(err instanceof Error ? err.message : 'خطایی رخ داد، دوباره تلاش کن.');

        store.showToast(message, 'error');
    }
}
