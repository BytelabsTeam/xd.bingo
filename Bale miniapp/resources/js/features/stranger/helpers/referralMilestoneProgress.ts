import type {
    ReferralMilestoneItem,
    ReferralMilestoneKey,
    ReferralNextMilestone,
    ReferralRewardsSummary,
} from '@/platform/api/types';

/** Hardcoded Ultra threshold — ladder max for fill percent (contract 10.0.0). */
export const REFERRAL_ULTRA_THRESHOLD = 20;

export const REFERRAL_ONBOARDING_NOTICE =
    'فقط دعوت‌هایی حساب می‌شوند که دوستت آنبوردینگ را کامل کرده باشد.';

const PLAN_LABELS: Record<ReferralMilestoneKey, string> = {
    pro: 'پرو',
    plus: 'پلاس',
    ultra: 'اولترا',
};

export function referralPlanLabel(key: string | null | undefined): string {
    const normalized = String(key ?? '').toLowerCase() as ReferralMilestoneKey;
    return PLAN_LABELS[normalized] ?? key ?? '';
}

export function referralFillPercent(qualifiedCount: number): number {
    const count = Math.max(0, Number(qualifiedCount) || 0);
    return Math.min(100, Math.round((count / REFERRAL_ULTRA_THRESHOLD) * 100));
}

export function isReferralLadderComplete(summary: ReferralRewardsSummary | null | undefined): boolean {
    if (!summary) {
        return false;
    }
    if (summary.next_milestone == null && summary.qualified_count >= REFERRAL_ULTRA_THRESHOLD) {
        return true;
    }
    const ultra = summary.milestones.find((m) => m.milestone_key === 'ultra');
    return Boolean(ultra?.claimed) && summary.next_milestone == null;
}

export function referralProgressCta(summary: ReferralRewardsSummary | null | undefined): string {
    if (!summary) {
        return '۵ دعوت تا پرو';
    }
    if (isReferralLadderComplete(summary)) {
        return 'همه پاداش‌ها فعال شد';
    }
    const next = summary.next_milestone;
    if (!next) {
        return 'همه پاداش‌ها فعال شد';
    }
    const remaining = Math.max(0, next.remaining);
    const plan = referralPlanLabel(next.plan_code);
    if (remaining <= 0) {
        return `${plan} در حال فعال‌سازی`;
    }
    return `${remaining.toLocaleString('fa-IR')} دعوت تا ${plan}`;
}

export function referralQualifiedCountLabel(qualifiedCount: number): string {
    const n = Math.max(0, Number(qualifiedCount) || 0);
    return `${n.toLocaleString('fa-IR')} دعوت موفق`;
}

/** Localize Core `cta_key` from ReferralMilestoneReached. */
export function localizeReferralMilestoneCtaKey(ctaKey: string | null | undefined): string {
    switch (String(ctaKey ?? '').trim()) {
        case 'referral.milestone.cta.next_plus':
            return 'پلن پرو فعال شد. ۵ دوست دیگر دعوت کن تا پلاس یک‌ماهه بگیری.';
        case 'referral.milestone.cta.next_ultra':
            return 'پلن پلاس فعال شد. ۱۰ دوست دیگر دعوت کن تا اولترا یک‌ماهه بگیری.';
        case 'referral.milestone.cta.complete':
            return 'پلن اولترا فعال شد. همه پاداش‌های دعوت فعال شد.';
        default:
            return 'پلن دعوت فعال شد.';
    }
}

export function referralQualifiedProgressToast(
    qualifiedCount: number,
    nextMilestone: ReferralNextMilestone | null | undefined,
): string {
    const count = Math.max(0, Number(qualifiedCount) || 0);
    if (!nextMilestone) {
        return `دعوت موفق ثبت شد (${count.toLocaleString('fa-IR')} دعوت). همه پاداش‌ها فعال شد.`;
    }
    const remaining = Math.max(0, nextMilestone.remaining);
    const plan = referralPlanLabel(nextMilestone.plan_code);
    return `دعوت موفق ثبت شد (${count.toLocaleString('fa-IR')} دعوت). ${remaining.toLocaleString('fa-IR')} دعوت تا ${plan}.`;
}

export function milestoneMarkerState(
    milestones: ReferralMilestoneItem[],
    key: ReferralMilestoneKey,
): { claimed: boolean; granted: boolean } {
    const item = milestones.find((m) => m.milestone_key === key);
    return {
        claimed: Boolean(item?.claimed),
        granted: Boolean(item?.granted),
    };
}
