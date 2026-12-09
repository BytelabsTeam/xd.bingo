import { ApiError, ensureAuthenticated } from '@/platform/api/client';
import {
    fetchMiniappBootstrapRaw,
    isOnboardingCompletedFromBootstrapProfile,
    mapMiniappBootstrap,
} from '@/platform/api/coreMappers';
import type { BootstrapData } from '@/platform/api/types';
import type { RealtimeConfig } from '@/features/chat/types';
import { ensureRealtime } from '@/features/chat/controllers/realtimeController';
import { waitUntilMemberRpcReady } from '@/features/chat/realtime/memberRpcReady';
import { isCoreUnavailableError } from '@/platform/errors/coreAvailability';
import { isPostOnboardingHandoff } from '@/platform/lib/profileCache';
import { completeSplashWork, setSplashProgress } from '@/platform/splash';

const POST_ONBOARDING_RETRY_DELAYS_MS = [500, 1000, 2000];

export interface OnboardingGateResult {
    bootstrap: BootstrapData;
    realtime?: RealtimeConfig;
}

function sleep(ms: number): Promise<void> {
    return new Promise((resolve) => {
        window.setTimeout(resolve, ms);
    });
}

/** True for the Mini App onboarding gate's 409 response (see `EnsureMiniAppOnboardingCompleted`). */
export function isOnboardingIncompleteError(err: unknown): boolean {
    if (!(err instanceof ApiError) || err.status !== 409) {
        return false;
    }

    const data = err.data as { onboarding_completed?: boolean } | undefined;
    return data?.onboarding_completed === false;
}

function isRetryablePostOnboardingError(err: unknown): boolean {
    return isCoreUnavailableError(err) || isOnboardingIncompleteError(err);
}

function onboardingIncompleteError(): ApiError {
    return new ApiError('آنبوردینگ تکمیل نشده است.', 409, { onboarding_completed: false });
}

/**
 * Incomplete members must not enter stranger-chat. Contract 5.0.0: connect Echo
 * first, then parallel `client-bootstrap-*` slices (no HTTP mega-bootstrap).
 * Throws the same 409 shape so the bootstrap failure handler redirects to onboarding.
 */
export async function assertOnboardingCompleted(): Promise<OnboardingGateResult> {
    await ensureAuthenticated();

    const ok = await ensureRealtime({});
    if (!ok) {
        throw new ApiError('اتصال به سرور برقرار نشد.', 503, { code: 'realtime.not_connected' });
    }
    await waitUntilMemberRpcReady();

    const shouldRetry = isPostOnboardingHandoff();
    const maxAttempts = shouldRetry ? POST_ONBOARDING_RETRY_DELAYS_MS.length + 1 : 1;

    let lastErr: unknown;

    for (let attempt = 0; attempt < maxAttempts; attempt += 1) {
        if (attempt > 0) {
            await sleep(POST_ONBOARDING_RETRY_DELAYS_MS[attempt - 1] ?? 2000);
        }

        try {
            setSplashProgress(3);
            const raw = await fetchMiniappBootstrapRaw({
                onSliceDone: () => completeSplashWork('bootstrap_slice'),
            });
            if (isOnboardingCompletedFromBootstrapProfile(raw.profile)) {
                return {
                    bootstrap: mapMiniappBootstrap(raw),
                    realtime: raw.realtime,
                };
            }

            lastErr = onboardingIncompleteError();
            if (!shouldRetry || attempt === maxAttempts - 1) {
                break;
            }
        } catch (err) {
            lastErr = err;
            if (!shouldRetry || !isRetryablePostOnboardingError(err) || attempt === maxAttempts - 1) {
                throw err;
            }
        }
    }

    throw lastErr;
}
