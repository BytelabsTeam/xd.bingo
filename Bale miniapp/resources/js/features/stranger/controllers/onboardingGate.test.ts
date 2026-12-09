import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { ApiError } from '@/platform/api/client';
import { routes } from '@/platform/api/endpoints';
import {
    assertOnboardingCompleted,
    isOnboardingIncompleteError,
} from './onboardingGate';

const ensureAuthenticated = vi.hoisted(() => vi.fn());
const fetchMiniappBootstrapRaw = vi.hoisted(() => vi.fn());
const isPostOnboardingHandoff = vi.hoisted(() => vi.fn(() => false));
const ensureRealtime = vi.hoisted(() => vi.fn(async () => true));
const waitUntilMemberRpcReady = vi.hoisted(() => vi.fn(async () => undefined));
const setSplashProgress = vi.hoisted(() => vi.fn());
const completeSplashWork = vi.hoisted(() => vi.fn());

vi.mock('@/platform/api/client', () => ({
    ApiError: class ApiError extends Error {
        constructor(message: string, public readonly status: number, public readonly data?: unknown) {
            super(message);
            this.name = 'ApiError';
        }
    },
    ensureAuthenticated: (...args: unknown[]) => ensureAuthenticated(...args),
}));

vi.mock('@/features/chat/controllers/realtimeController', () => ({
    ensureRealtime: (...args: unknown[]) => ensureRealtime(...args),
}));

vi.mock('@/features/chat/realtime/memberRpcReady', () => ({
    waitUntilMemberRpcReady: (...args: unknown[]) => waitUntilMemberRpcReady(...args),
}));

vi.mock('@/platform/splash', () => ({
    setSplashProgress: (...args: unknown[]) => setSplashProgress(...args),
    completeSplashWork: (...args: unknown[]) => completeSplashWork(...args),
}));

vi.mock('@/platform/api/coreMappers', () => ({
    fetchMiniappBootstrapRaw: (...args: unknown[]) => fetchMiniappBootstrapRaw(...args),
    isOnboardingCompletedFromBootstrapProfile: (profile: Record<string, unknown> | undefined) =>
        profile?.onboarding_completed === true,
    mapMiniappBootstrap: (raw: {
        profile?: Record<string, unknown>;
        subscription?: unknown;
        entitlements?: unknown;
        remaining_quotas?: unknown;
    }) => ({
        ...(typeof raw.profile?.is_beta === 'boolean' ? { is_beta: raw.profile.is_beta } : {}),
        ...(typeof raw.profile?.is_admin === 'boolean' ? { is_admin: raw.profile.is_admin } : {}),
        subscription: raw.subscription ?? null,
        entitlements: (raw.entitlements as Record<string, unknown>) ?? {},
        remaining_quotas: (raw.remaining_quotas as Record<string, number | null>) ?? {},
        profile_complete: true,
        in_queue: false,
        pending_incoming_requests: 0,
        waiting_requests_count: 0,
    }),
}));

vi.mock('@/platform/errors/coreAvailability', () => ({
    isCoreUnavailableError: () => false,
}));

vi.mock('@/platform/lib/profileCache', () => ({
    isPostOnboardingHandoff: () => isPostOnboardingHandoff(),
}));

describe('isOnboardingIncompleteError', () => {
    it('detects the 409 onboarding gate payload', () => {
        expect(isOnboardingIncompleteError(new ApiError('x', 409, { onboarding_completed: false }))).toBe(true);
        expect(isOnboardingIncompleteError(new ApiError('x', 409, { onboarding_completed: true }))).toBe(false);
        expect(isOnboardingIncompleteError(new ApiError('x', 422, { onboarding_completed: false }))).toBe(false);
        expect(isOnboardingIncompleteError(new Error('x'))).toBe(false);
    });
});

describe('assertOnboardingCompleted', () => {
    beforeEach(() => {
        fetchMiniappBootstrapRaw.mockReset();
        ensureAuthenticated.mockReset();
        ensureAuthenticated.mockResolvedValue(undefined);
        ensureRealtime.mockReset();
        ensureRealtime.mockResolvedValue(true);
        waitUntilMemberRpcReady.mockReset();
        waitUntilMemberRpcReady.mockResolvedValue(undefined);
        setSplashProgress.mockClear();
        completeSplashWork.mockClear();
    });

    afterEach(() => {
        vi.clearAllMocks();
    });

    it('resolves with BootstrapData when Core reports onboarding_completed true', async () => {
        fetchMiniappBootstrapRaw.mockResolvedValue({
            profile: {
                id: 1,
                display_name: 'Ali',
                onboarding_completed: true,
                verification_status: 'Unverified',
            },
            subscription: {
                plan: { code: 'pro', name: 'Pro', is_free_tier: false, sort_order: 1 },
                starts_at: null,
                ends_at: null,
                source: 'purchase',
            },
            remaining_quotas: {
                'like.send': 3,
                'like.unlock': 5,
            },
        });
        const result = await assertOnboardingCompleted();
        expect(ensureAuthenticated).toHaveBeenCalledOnce();
        expect(fetchMiniappBootstrapRaw).toHaveBeenCalledWith({
            onSliceDone: expect.any(Function),
        });
        expect(setSplashProgress).toHaveBeenCalledWith(3);
        expect(setSplashProgress.mock.invocationCallOrder[0]).toBeLessThan(
            fetchMiniappBootstrapRaw.mock.invocationCallOrder[0]!,
        );
        const fetchOptions = fetchMiniappBootstrapRaw.mock.calls[0]?.[0] as { onSliceDone?: () => void };
        fetchOptions.onSliceDone?.();
        expect(completeSplashWork).toHaveBeenCalledWith('bootstrap_slice');
        expect(result.bootstrap.subscription).toMatchObject({
            plan: expect.objectContaining({ code: 'pro' }),
        });
        expect(result.bootstrap.is_beta).toBeUndefined();
        expect(result.bootstrap.remaining_quotas?.['like.unlock']).toBe(5);
    });

    it('passes through bootstrap.realtime when present', async () => {
        fetchMiniappBootstrapRaw.mockResolvedValue({
            profile: { id: 1, onboarding_completed: true },
            realtime: {
                broadcaster: 'reverb',
                key: 'k',
                host: 'localhost',
                port: 8080,
                scheme: 'http',
                auth_endpoint: 'http://localhost/api/broadcasting/auth',
                user_channel: 'private-user.1',
            },
        });
        const result = await assertOnboardingCompleted();
        expect(result.realtime?.user_channel).toBe('private-user.1');
    });

    it('throws 409 with onboarding_completed false when incomplete', async () => {
        fetchMiniappBootstrapRaw.mockResolvedValue({
            profile: { onboarding_completed: false, id: 2 },
        });
        await expect(assertOnboardingCompleted()).rejects.toMatchObject({
            status: 409,
            data: { onboarding_completed: false },
        });
    });

    it('throws 409 when onboarding_completed is missing on a successful payload', async () => {
        fetchMiniappBootstrapRaw.mockResolvedValue({
            profile: { id: 3 },
        });
        await expect(assertOnboardingCompleted()).rejects.toBeInstanceOf(ApiError);
        await expect(assertOnboardingCompleted()).rejects.toMatchObject({
            status: 409,
            data: { onboarding_completed: false },
        });
    });
});

describe('onboarding gate redirect contract', () => {
    it('routes incomplete members to ai onboarding', () => {
        expect(routes.aiOnboarding).toBe('/miniapp/onboarding');
    });
});
