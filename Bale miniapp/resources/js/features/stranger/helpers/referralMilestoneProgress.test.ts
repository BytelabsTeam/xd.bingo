import { describe, expect, it } from 'vitest';
import type { ReferralRewardsSummary } from '@/platform/api/types';
import {
    isReferralLadderComplete,
    localizeReferralMilestoneCtaKey,
    milestoneMarkerState,
    referralFillPercent,
    referralPlanLabel,
    referralProgressCta,
    referralQualifiedCountLabel,
    referralQualifiedProgressToast,
    REFERRAL_ONBOARDING_NOTICE,
    REFERRAL_ULTRA_THRESHOLD,
} from './referralMilestoneProgress';

function summary(partial: Partial<ReferralRewardsSummary>): ReferralRewardsSummary {
    return {
        qualified_count: 0,
        program_started_at: null,
        milestones: [],
        next_milestone: null,
        ...partial,
    };
}

describe('referralMilestoneProgress', () => {
    it('computes fill percent across ladder points', () => {
        expect(referralFillPercent(0)).toBe(0);
        expect(referralFillPercent(3)).toBe(15);
        expect(referralFillPercent(5)).toBe(25);
        expect(referralFillPercent(7)).toBe(35);
        expect(referralFillPercent(10)).toBe(50);
        expect(referralFillPercent(15)).toBe(75);
        expect(referralFillPercent(20)).toBe(100);
        expect(referralFillPercent(25)).toBe(100);
        expect(referralFillPercent(-2)).toBe(0);
        expect(REFERRAL_ULTRA_THRESHOLD).toBe(20);
    });

    it('builds CTA for remaining and complete states', () => {
        expect(referralProgressCta(null)).toBe('۵ دعوت تا پرو');
        expect(
            referralProgressCta(
                summary({
                    qualified_count: 7,
                    next_milestone: {
                        milestone_key: 'plus',
                        plan_code: 'plus',
                        threshold: 10,
                        remaining: 3,
                    },
                }),
            ),
        ).toBe('۳ دعوت تا پلاس');

        expect(
            referralProgressCta(
                summary({
                    qualified_count: 20,
                    next_milestone: null,
                    milestones: [
                        {
                            milestone_key: 'ultra',
                            threshold: 20,
                            plan_code: 'ultra',
                            duration: '1_month',
                            claimed: true,
                            granted: true,
                            claimed_at: '2026-10-03T00:00:00Z',
                        },
                    ],
                }),
            ),
        ).toBe('همه پاداش‌ها فعال شد');
    });

    it('detects ladder complete', () => {
        expect(isReferralLadderComplete(summary({ qualified_count: 20, next_milestone: null }))).toBe(
            true,
        );
        expect(
            isReferralLadderComplete(
                summary({
                    qualified_count: 7,
                    next_milestone: {
                        milestone_key: 'plus',
                        plan_code: 'plus',
                        threshold: 10,
                        remaining: 3,
                    },
                }),
            ),
        ).toBe(false);
    });

    it('localizes milestone cta keys', () => {
        expect(localizeReferralMilestoneCtaKey('referral.milestone.cta.next_plus')).toContain('پلاس');
        expect(localizeReferralMilestoneCtaKey('referral.milestone.cta.next_ultra')).toContain(
            'اولترا',
        );
        expect(localizeReferralMilestoneCtaKey('referral.milestone.cta.complete')).toContain(
            'همه پاداش',
        );
        expect(localizeReferralMilestoneCtaKey('unknown')).toContain('فعال شد');
    });

    it('builds qualified toast and count labels', () => {
        expect(referralQualifiedCountLabel(7)).toContain('۷');
        expect(
            referralQualifiedProgressToast(3, {
                milestone_key: 'pro',
                plan_code: 'pro',
                threshold: 5,
                remaining: 2,
            }),
        ).toContain('پرو');
        expect(referralQualifiedProgressToast(20, null)).toContain('همه پاداش');
        expect(REFERRAL_ONBOARDING_NOTICE).toContain('آنبوردینگ');
    });

    it('maps plan labels and marker state', () => {
        expect(referralPlanLabel('pro')).toBe('پرو');
        expect(referralPlanLabel('plus')).toBe('پلاس');
        expect(referralPlanLabel('ultra')).toBe('اولترا');
        expect(
            milestoneMarkerState(
                [
                    {
                        milestone_key: 'pro',
                        threshold: 5,
                        plan_code: 'pro',
                        duration: '1_month',
                        claimed: true,
                        granted: false,
                        claimed_at: null,
                    },
                ],
                'pro',
            ),
        ).toEqual({ claimed: true, granted: false });
        expect(milestoneMarkerState([], 'plus')).toEqual({ claimed: false, granted: false });
    });
});
