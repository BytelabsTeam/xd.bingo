import { beforeEach, describe, expect, it, vi } from 'vitest';

const apiGet = vi.hoisted(() => vi.fn());
const showToast = vi.hoisted(() => vi.fn());
const setReferralSummary = vi.hoisted(() => vi.fn());
const setReferralHubPreview = vi.hoisted(() => vi.fn());
const setReferralInvites = vi.hoisted(() => vi.fn());
const setReferralCode = vi.hoisted(() => vi.fn());
const refreshPlanMe = vi.hoisted(() => vi.fn(async () => null));

const storeState = vi.hoisted(() => ({
    currentScreen: 'referral' as string,
    referralCode: {
        referral_code: 'ABC123',
        share_url: 'https://t.me/bot/miniapp?startapp=ref_ABC123',
        share_urls: { Telegram: 'https://t.me/bot/miniapp?startapp=ref_ABC123' },
    },
}));

vi.mock('@/platform/api/client', () => ({
    apiGet,
    apiPost: vi.fn(),
}));

vi.mock('./plansController', () => ({
    refreshPlanMe,
}));

vi.mock('./navigationController', () => ({
    showScreen: vi.fn(),
}));

vi.mock('../state/strangerStore', () => ({
    useStrangerStore: {
        getState: () => ({
            currentScreen: storeState.currentScreen,
            referralCode: storeState.referralCode,
            showToast,
            setReferralSummary,
            setReferralHubPreview,
            setReferralInvites,
            setReferralCode,
            setReferralLoading: vi.fn(),
            setReferralHubPreviewLoading: vi.fn(),
            setReferralApplying: vi.fn(),
            resetReferralScreen: vi.fn(),
        }),
    },
}));

import {
    handleReferralMilestoneReachedNotification,
    handleReferralQualifiedNotification,
} from './referralController';

describe('referral milestone realtime handlers', () => {
    beforeEach(() => {
        vi.clearAllMocks();
        storeState.currentScreen = 'referral';
        apiGet.mockImplementation(async (path: string) => {
            if (path === '/referral/rewards-summary') {
                return {
                    qualified_count: 5,
                    milestones: [],
                    next_milestone: {
                        milestone_key: 'plus',
                        plan_code: 'plus',
                        threshold: 10,
                        remaining: 5,
                    },
                };
            }
            if (path === '/referral/invites') {
                return { items: [] };
            }
            return {};
        });
    });

    it('toasts progress and refreshes summary on ReferralQualified', async () => {
        await handleReferralQualifiedNotification({
            referee_id: 88,
            qualified_count: 3,
            next_milestone: {
                milestone_key: 'pro',
                plan_code: 'pro',
                threshold: 5,
                remaining: 2,
            },
        });

        expect(showToast).toHaveBeenCalledWith(expect.stringContaining('پرو'), 'success');
        expect(apiGet).toHaveBeenCalledWith('/referral/rewards-summary');
        expect(setReferralSummary).toHaveBeenCalled();
        expect(refreshPlanMe).not.toHaveBeenCalled();
    });

    it('toasts cta_key, refreshes plans and summary on ReferralMilestoneReached', async () => {
        await handleReferralMilestoneReachedNotification({
            milestone_key: 'pro',
            plan_code: 'pro',
            cta_key: 'referral.milestone.cta.next_plus',
            qualified_count: 5,
        });

        expect(showToast).toHaveBeenCalledWith(expect.stringContaining('پلاس'), 'success');
        expect(refreshPlanMe).toHaveBeenCalled();
        expect(apiGet).toHaveBeenCalledWith('/referral/rewards-summary');
        expect(setReferralSummary).toHaveBeenCalled();
    });
});
