import { describe, expect, it } from 'vitest';
import { mapReferralHubPreview, mapReferralRewards } from './coreMappers';
import type { ReferralCode } from './types';

describe('mapReferralRewards (contract 10.0.0)', () => {
    it('maps a happy-path milestone summary', () => {
        const summary = mapReferralRewards({
            qualified_count: 7,
            program_started_at: '2026-10-03T00:00:00+00:00',
            milestones: [
                {
                    milestone_key: 'pro',
                    threshold: 5,
                    plan_code: 'pro',
                    duration: '1_month',
                    claimed: true,
                    granted: true,
                    claimed_at: '2026-10-03T12:00:00+00:00',
                },
                {
                    milestone_key: 'plus',
                    threshold: 10,
                    plan_code: 'plus',
                    duration: '1_month',
                    claimed: false,
                    granted: false,
                    claimed_at: null,
                },
            ],
            next_milestone: {
                milestone_key: 'plus',
                plan_code: 'plus',
                threshold: 10,
                remaining: 3,
            },
        });

        expect(summary.qualified_count).toBe(7);
        expect(summary.program_started_at).toBe('2026-10-03T00:00:00+00:00');
        expect(summary.milestones).toHaveLength(2);
        expect(summary.milestones[0]?.claimed).toBe(true);
        expect(summary.milestones[0]?.granted).toBe(true);
        expect(summary.next_milestone?.remaining).toBe(3);
        expect(summary.next_milestone?.plan_code).toBe('plus');
    });

    it('maps jump claims with granted false on lower milestones', () => {
        const summary = mapReferralRewards({
            qualified_count: 20,
            milestones: [
                {
                    milestone_key: 'pro',
                    threshold: 5,
                    plan_code: 'pro',
                    claimed: true,
                    granted: false,
                },
                {
                    milestone_key: 'plus',
                    threshold: 10,
                    plan_code: 'plus',
                    claimed: true,
                    granted: false,
                },
                {
                    milestone_key: 'ultra',
                    threshold: 20,
                    plan_code: 'ultra',
                    claimed: true,
                    granted: true,
                },
            ],
            next_milestone: null,
        });

        expect(summary.milestones[0]?.granted).toBe(false);
        expect(summary.milestones[2]?.granted).toBe(true);
        expect(summary.next_milestone).toBeNull();
    });

    it('defaults safely when fields are missing', () => {
        const summary = mapReferralRewards({});
        expect(summary).toEqual({
            qualified_count: 0,
            program_started_at: null,
            milestones: [],
            next_milestone: null,
        });
    });

    it('builds hub preview from code + summary', () => {
        const code: ReferralCode = {
            referral_code: 'ABC123',
            share_url: 'https://t.me/bot/miniapp?startapp=ref_ABC123',
            share_urls: { Telegram: 'https://t.me/bot/miniapp?startapp=ref_ABC123' },
        };
        const summary = mapReferralRewards({
            qualified_count: 4,
            next_milestone: {
                milestone_key: 'pro',
                plan_code: 'pro',
                threshold: 5,
                remaining: 1,
            },
        });
        const preview = mapReferralHubPreview(code, summary);
        expect(preview.qualified_count).toBe(4);
        expect(preview.next_milestone?.remaining).toBe(1);
        expect(preview).not.toHaveProperty('total_coins_earned');
    });
});
