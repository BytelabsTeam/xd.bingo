// Pricing helpers for subscription plan prices (contract 7.0.0).
// Core reports every amount in Rial; the UI displays Toman (Rial ÷ 10).

import type { PlanPrice, PlanEntitlement, PlanEntitlementsMap } from '@/platform/api/types';

/** Convert a Rial amount to Toman. */
export function rialToToman(rial: number): number {
    return Math.round(rial / 10);
}

/** Format a Rial amount as a Persian-localized Toman string (digits only). */
export function formatToman(rial: number): string {
    return rialToToman(rial).toLocaleString('fa-IR');
}

/** Brutal UI — e.g. `20,000 ریال` */
export function formatRialDisplay(rial: number): string {
    return `${rial.toLocaleString('en-US')} ریال`;
}

/** A price row has no computable amount. */
export function isUnpriceable(price: PlanPrice): boolean {
    return price.price_irr === null || price.price_irr === undefined;
}

/** True when the price carries a real discount worth surfacing in the UI. */
export function hasDiscount(price: PlanPrice): boolean {
    return !isUnpriceable(price)
        && price.discount_percent !== null
        && price.discount_percent > 0
        && (price.base_price_irr ?? 0) > (price.price_irr ?? 0);
}

/** Persian "٪X تخفیف" label, or null when there is no discount to show. */
export function discountLabel(price: PlanPrice): string | null {
    if (!hasDiscount(price)) {
        return null;
    }
    return `${(price.discount_percent as number).toLocaleString('fa-IR')}٪ تخفیف`;
}

const DURATION_MONTHS: Record<string, number> = {
    '1_month': 1,
    '6_months': 6,
    '1_year': 12,
};

const DURATION_LABELS: Record<string, string> = {
    '1_month': '۱ ماهه',
    '6_months': '۶ ماهه',
    '1_year': '۱ ساله',
};

const DURATION_SHORT: Record<string, string> = {
    '1_month': '۱ ماه',
    '6_months': '۶ ماه',
    '1_year': '۱ سال',
};

export function planDurationLabel(duration: string): string {
    return DURATION_LABELS[duration] ?? duration;
}

export function planDurationShort(duration: string): string {
    return DURATION_SHORT[duration] ?? duration;
}

export function planDurationMonths(duration: string): number {
    return DURATION_MONTHS[duration] ?? 1;
}

/** Average monthly cost in Rial for longer durations (for "از X تومان / ماه"). */
export function monthlyEquivalentRial(price: PlanPrice): number | null {
    if (isUnpriceable(price) || price.price_irr === null) {
        return null;
    }
    const months = planDurationMonths(price.duration);
    if (months <= 1) {
        return price.price_irr;
    }
    return Math.round(price.price_irr / months);
}

/** Cheapest purchasable price on a plan (for collapsed "از …" teaser). */
export function cheapestPurchasablePrice(prices: PlanPrice[]): PlanPrice | null {
    const usable = prices.filter((p) => p.is_purchasable && !isUnpriceable(p) && p.is_active !== false);
    if (usable.length === 0) {
        return null;
    }
    return [...usable].sort((a, b) => (a.price_irr ?? Infinity) - (b.price_irr ?? Infinity))[0] ?? null;
}

/** Prefer highlighting the longest discounted duration as "بهترین ارزش". */
export function isBestValuePrice(price: PlanPrice, siblings: PlanPrice[]): boolean {
    if (isUnpriceable(price) || !price.is_purchasable) {
        return false;
    }
    const months = planDurationMonths(price.duration);
    if (months <= 1) {
        return false;
    }
    const candidates = siblings.filter((p) => p.is_purchasable && !isUnpriceable(p));
    if (candidates.length < 2) {
        return false;
    }
    const longest = [...candidates].sort(
        (a, b) => planDurationMonths(b.duration) - planDurationMonths(a.duration),
    )[0];
    return longest?.id === price.id;
}

const ENTITLEMENT_LABELS: Record<string, string> = {
    discovery_profiles: 'پروفایل در دیسکاوری',
    discovery_boost_days: 'روز بوست دیسکاوری',
    like_send: 'لایک',
    like_unlock: 'باز کردن لایک‌ها',
    profile_view_unlock: 'باز کردن بازدیدها',
    direct_message: 'پیام مستقیم',
    tag_pair_match: 'مچ تگ‌جفت',
    chat_ai_suggest: 'پیشنهاد AI چت',
    truth_or_dare: 'حقیقت یا جرات',
    quiz_battle: 'مسابقه کوییز',
};

const HIGHLIGHT_KEYS = [
    'like_send',
    'direct_message',
    'like_unlock',
    'discovery_profiles',
    'discovery_boost_days',
] as const;

function formatEntitlementValue(ent: PlanEntitlement): string | null {
    const access = String(ent.access ?? '');
    if (access === 'denied') {
        return null;
    }
    if (access === 'unlimited') {
        return 'نامحدود';
    }
    if (access === 'binary') {
        return 'فعال';
    }
    if (access === 'quota' && ent.quota_limit != null) {
        return ent.quota_limit.toLocaleString('fa-IR');
    }
    return null;
}

/** Short benefit bullets for a plan card (max 4). */
export function planBenefitLines(entitlements?: PlanEntitlementsMap | null): string[] {
    if (!entitlements) {
        return [];
    }
    const lines: string[] = [];
    for (const key of HIGHLIGHT_KEYS) {
        const ent = entitlements[key];
        if (!ent) {
            continue;
        }
        const value = formatEntitlementValue(ent);
        if (!value) {
            continue;
        }
        const label = ENTITLEMENT_LABELS[key] ?? key;
        lines.push(value === 'فعال' || value === 'نامحدود' ? `${label}: ${value}` : `${value} ${label}`);
        if (lines.length >= 4) {
            break;
        }
    }
    return lines;
}
