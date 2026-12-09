import { afterEach, describe, expect, it, vi } from 'vitest';
import {
    isOnboardingCompletedFromBootstrapProfile,
    mapCoreProfile,
    mapMiniappBootstrap,
    mapPlansMe,
    mapSubscriptionPlans,
    type MiniappBootstrapPayload,
} from './coreMappers';

function stubSessionStorage(): void {
    const store = new Map<string, string>();
    vi.stubGlobal('sessionStorage', {
        getItem: (key: string) => store.get(key) ?? null,
        setItem: (key: string, value: string) => {
            store.set(key, value);
        },
        removeItem: (key: string) => {
            store.delete(key);
        },
        clear: () => {
            store.clear();
        },
    });
}

describe('mapMiniappBootstrap', () => {
    afterEach(() => {
        vi.unstubAllGlobals();
        vi.restoreAllMocks();
    });

    it('maps Core slim bootstrap payload into BootstrapData', () => {
        stubSessionStorage();
        const raw: MiniappBootstrapPayload = {
            profile: {
                id: 42,
                display_name: 'سارا',
                gender: 'Female',
                avatar_path: null,
                onboarding_completed: true,
                verification_status: 'Verified',
            },
            subscription: {
                plan: { id: 1, code: 'free', name: 'Free', is_free_tier: true, sort_order: 0 },
                starts_at: null,
                ends_at: null,
                source: null,
            },
            entitlements: {},
            remaining_quotas: {
                discovery_profiles: 50,
                like_send: 10,
            },
            likes: { received_count: 4 },
        };

        const data = mapMiniappBootstrap(raw);

        expect(data.in_queue).toBe(false);
        expect(data.is_beta).toBeUndefined();
        expect(data.is_admin).toBeUndefined();
        expect(data.subscription?.plan.code).toBe('free');
        expect(data.remaining_quotas?.like_send).toBe(10);
        expect(data.pending_incoming_requests).toBe(0);
        expect(data.waiting_requests_count).toBe(0);
        expect(data.likes_received_count).toBe(4);
        expect(data.profile?.user_id).toBe(42);
        expect(data.profile?.display_name).toBe('سارا');
        expect(data.profile?.is_verified).toBe(true);
        expect(data.profile_complete).toBe(false);
        expect(data.primary_face_ready).toBe(false);
    });

    it('maps is_beta and is_admin from slim bootstrap profile', () => {
        stubSessionStorage();
        const data = mapMiniappBootstrap({
            profile: {
                id: 42,
                display_name: 'سارا',
                onboarding_completed: true,
                is_beta: true,
                is_admin: false,
            },
            likes: { received_count: 0 },
        });

        expect(data.is_beta).toBe(true);
        expect(data.is_admin).toBe(false);
        expect(data.profile?.is_beta).toBe(true);
        expect(data.profile?.is_admin).toBe(false);
    });

    it('maps profile_completed from Core bootstrap (3.13.0)', () => {
        stubSessionStorage();
        const data = mapMiniappBootstrap({
            profile: {
                id: 42,
                display_name: 'سارا',
                onboarding_completed: true,
                profile_completed: true,
                profile_completion_version: 1,
            },
            likes: { received_count: 0 },
        });

        expect(data.profile_complete).toBe(true);
        expect(data.profile?.is_complete).toBe(true);
        expect(data.profile?.profile_completion_version).toBe(1);
    });

    it('maps nested province/city from bootstrap profile (3.7.0)', () => {
        stubSessionStorage();
        const data = mapMiniappBootstrap({
            profile: {
                id: 42,
                display_name: 'سارا',
                onboarding_completed: true,
                province: { id: 8, name: 'تهران', slug: 'tehran' },
                city: { id: 301, name: 'تهران', slug: 'tehran-city', province_id: 8 },
            },
            likes: { received_count: 0 },
        });

        expect(data.profile?.province?.id).toBe(8);
        expect(data.profile?.province?.name_fa).toBe('تهران');
        expect(data.profile?.city?.id).toBe(301);
        expect(data.profile?.city?.name_fa).toBe('تهران');
    });

    it('defaults plan slices when omitted', () => {
        stubSessionStorage();
        const data = mapMiniappBootstrap({
            profile: {
                id: 1,
                onboarding_completed: true,
            },
        });

        expect(data.subscription).toBeNull();
        expect(data.scheduled).toBeNull();
        expect(data.entitlements).toEqual({});
        expect(data.remaining_quotas).toEqual({});
    });
});

describe('mapSubscriptionPlans / mapPlansMe', () => {
    it('maps catalog plans with prices (IRR)', () => {
        const { plans } = mapSubscriptionPlans([
            {
                id: 2,
                code: 'pro',
                name: 'Pro',
                description: 'Pro subscription.',
                is_free_tier: false,
                is_active: true,
                sort_order: 1,
                prices: [
                    {
                        id: 5,
                        duration: '1_month',
                        discount_type: 'percentage',
                        discount_percent: 10,
                        base_price_irr: 1200000,
                        discount_amount_irr: 120000,
                        price_irr: 1080000,
                        is_purchasable: true,
                        is_active: true,
                        sort_order: 1,
                    },
                ],
                entitlements: {
                    like_send: { access: 'quota', quota_limit: 30, quota_period: 'discovery_period' },
                },
            },
            {
                id: 1,
                code: 'free',
                name: 'Free',
                is_free_tier: true,
                is_active: true,
                sort_order: 0,
                prices: [],
            },
        ]);

        expect(plans).toHaveLength(1);
        expect(plans[0]?.code).toBe('pro');
        expect(plans[0]?.prices[0]?.id).toBe(5);
        expect(plans[0]?.prices[0]?.price_irr).toBe(1080000);
    });

    it('maps plans/me snapshot', () => {
        const me = mapPlansMe({
            subscription: {
                plan: { id: 2, code: 'pro', name: 'Pro', is_free_tier: false, sort_order: 1 },
                starts_at: '2026-01-01T00:00:00Z',
                ends_at: '2026-02-01T00:00:00Z',
                source: 'purchase',
            },
            scheduled: null,
            entitlements: {
                like_send: { access: 'quota', quota_limit: 30 },
            },
            remaining_quotas: { like_send: 12, discovery_profiles: null },
        });

        expect(me.subscription?.plan.code).toBe('pro');
        expect(me.remaining_quotas.like_send).toBe(12);
        expect(me.remaining_quotas.discovery_profiles).toBeNull();
        expect(me.entitlements.like_send?.access).toBe('quota');
    });
});

describe('isOnboardingCompletedFromBootstrapProfile', () => {
    it('reads onboarding_completed flag', () => {
        expect(isOnboardingCompletedFromBootstrapProfile({ onboarding_completed: true })).toBe(true);
        expect(isOnboardingCompletedFromBootstrapProfile({ onboarding_completed: false })).toBe(false);
        expect(isOnboardingCompletedFromBootstrapProfile(undefined)).toBe(false);
    });
});

describe('mapCoreProfile', () => {
    it('maps basic profile fields', () => {
        const profile = mapCoreProfile({
            id: 9,
            display_name: 'Ali',
            gender: 'Male',
        });
        expect(profile.user_id).toBe(9);
        expect(profile.gender).toBe('male');
    });

    it('maps looking_for enum and null (contract 7.1.0)', () => {
        expect(mapCoreProfile({ id: 1, looking_for: 'LongTerm' }).looking_for).toBe('LongTerm');
        expect(mapCoreProfile({ id: 1, looking_for: null }).looking_for).toBeNull();
        expect(mapCoreProfile({ id: 1, looking_for: 'Nope' }).looking_for).toBeNull();
        expect(mapCoreProfile({ id: 1 }).looking_for).toBeUndefined();
    });

    it('maps primary_face_ready from Core (contract 7.3.0)', () => {
        expect(mapCoreProfile({ id: 1, primary_face_ready: true }).primary_face_ready).toBe(true);
        expect(mapCoreProfile({ id: 1, primary_face_ready: false }).primary_face_ready).toBe(false);
        expect(
            mapCoreProfile({
                id: 1,
                photos: [{ id: 2, url: 'a.jpg', is_primary: true, face_detected: true }],
            }).primary_face_ready,
        ).toBe(true);
    });

    it('trusts slim profile_completed=true when more_info/own_tags are omitted (bootstrap)', () => {
        expect(mapCoreProfile({
            id: 1,
            profile_completed: true,
        }).is_complete).toBe(true);
    });

    it('rejects Core profile_completed=true when full payload fails v2 checklist', () => {
        // Pre-11.0.0 Core v1 false positive: height + one Self tag.
        expect(mapCoreProfile({
            id: 1,
            profile_completed: true,
            bio: 'بیو',
            height: 170,
            more_info: {
                job: null,
                education: null,
                field_of_study: null,
                exercise: null,
                drinking: null,
                smoking: null,
            },
            own_tags: [{ id: 1, name: 'خنده‌رو', category: 'Personality' }],
            photos: [{ id: 2, url: 'a.jpg', is_primary: true, face_detected: true }],
        }).is_complete).toBe(false);
    });
});
