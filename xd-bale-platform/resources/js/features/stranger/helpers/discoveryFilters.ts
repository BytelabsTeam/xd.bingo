import type { DiscoveryFilters } from '@/platform/api/types';

export const DISCOVERY_AGE_BOUNDS = { min: 16, max: 80 } as const;
export const DISCOVERY_AGE_DEFAULT = { min: 18, max: 30 } as const;

export function hasActiveDiscoveryFilters(filters: DiscoveryFilters | null | undefined): boolean {
    if (!filters) {
        return false;
    }
    return filters.age_min != null
        || filters.age_max != null
        || (filters.province_id != null && filters.province_id > 0);
}

export function discoveryFiltersDraftFromStored(
    filters: DiscoveryFilters | null | undefined,
): { ageMin: number; ageMax: number; provinceId: string } {
    if (filters?.age_min != null && filters?.age_max != null) {
        return {
            ageMin: filters.age_min,
            ageMax: filters.age_max,
            provinceId: filters.province_id != null && filters.province_id > 0
                ? String(filters.province_id)
                : '',
        };
    }
    return {
        ageMin: DISCOVERY_AGE_DEFAULT.min,
        ageMax: DISCOVERY_AGE_DEFAULT.max,
        provinceId: filters?.province_id != null && filters.province_id > 0
            ? String(filters.province_id)
            : '',
    };
}

export function toDiscoveryFiltersPayload(
    ageMin: number,
    ageMax: number,
    provinceId: string,
): DiscoveryFilters {
    const province = provinceId.trim() !== '' ? Number(provinceId) : null;
    return {
        age_min: ageMin,
        age_max: ageMax,
        province_id: province != null && Number.isFinite(province) && province > 0
            ? province
            : null,
    };
}

export function clearedDiscoveryFiltersPayload(): DiscoveryFilters {
    return {
        age_min: null,
        age_max: null,
        province_id: null,
    };
}

function toPersianDigits(value: string | number): string {
    return String(value).replace(/\d/g, (digit) => '۰۱۲۳۴۵۶۷۸۹'[Number(digit)] ?? digit);
}

function pad2(value: number): string {
    return String(Math.max(0, value)).padStart(2, '0');
}

export type DiscoveryRefreshRemaining = {
    totalSeconds: number;
    hours: number;
    minutes: number;
    seconds: number;
    expired: boolean;
};

/** Parsed remaining time until discovery period refresh. */
export function getDiscoveryRefreshRemaining(
    expiresAt: string | null | undefined,
): DiscoveryRefreshRemaining | null {
    if (!expiresAt) {
        return null;
    }
    const ends = new Date(expiresAt).getTime();
    if (!Number.isFinite(ends)) {
        return null;
    }
    const ms = Math.max(0, ends - Date.now());
    const totalSeconds = Math.ceil(ms / 1000);
    return {
        totalSeconds,
        hours: Math.floor(totalSeconds / 3600),
        minutes: Math.floor((totalSeconds % 3600) / 60),
        seconds: totalSeconds % 60,
        expired: totalSeconds <= 0,
    };
}

/** Compact digital clock for cooldown UI (fa digits), e.g. ۲۳:۱۶ or ۰۱:۰۵:۰۹. */
export function formatDiscoveryRefreshClock(expiresAt: string | null | undefined): string {
    const remaining = getDiscoveryRefreshRemaining(expiresAt);
    if (!remaining) {
        return '––:––';
    }
    if (remaining.expired) {
        return '۰۰:۰۰';
    }
    const mm = toPersianDigits(pad2(remaining.minutes));
    const ss = toPersianDigits(pad2(remaining.seconds));
    if (remaining.hours > 0) {
        return `${toPersianDigits(pad2(remaining.hours))}:${mm}:${ss}`;
    }
    return `${mm}:${ss}`;
}

/** Human countdown until discovery period refresh (fa). */
export function formatDiscoveryRefreshCountdown(expiresAt: string | null | undefined): string {
    const remaining = getDiscoveryRefreshRemaining(expiresAt);
    if (!remaining) {
        return 'به‌زودی دوباره رفرش می‌شه';
    }
    if (remaining.expired) {
        return 'الان دوباره رفرش می‌شه';
    }

    const { hours, minutes, seconds } = remaining;
    const parts: string[] = [];
    if (hours > 0) {
        parts.push(`${toPersianDigits(hours)} ساعت`);
    }
    if (minutes > 0 || hours > 0) {
        parts.push(`${toPersianDigits(minutes)} دقیقه`);
    }
    if (hours === 0) {
        parts.push(`${toPersianDigits(seconds)} ثانیه`);
    }

    return `${parts.join(' و ')} دیگه دوباره رفرش می‌شه`;
}
