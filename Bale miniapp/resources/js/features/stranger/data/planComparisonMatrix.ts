/** Hardcoded subscription comparison matrix for the plans UI (display-only).
 *  Core enforces live quotas separately; keep this in sync when policy changes. */

export type PlanColumnCode = 'free' | 'pro' | 'plus' | 'ultra';

export type ComparisonCellKind = 'value' | 'unlimited' | 'denied';

export interface ComparisonCell {
    kind: ComparisonCellKind;
    /** Persian display text when kind is `value`; ignored for unlimited/denied. */
    label?: string;
}

export interface ComparisonRow {
    id: string;
    feature: string;
    cells: Record<PlanColumnCode, ComparisonCell>;
}

export const PLAN_COLUMN_CODES: PlanColumnCode[] = ['free', 'pro', 'plus', 'ultra'];

export const PLAN_COLUMN_FALLBACK_NAMES: Record<PlanColumnCode, string> = {
    free: 'رایگان',
    pro: 'پرو',
    plus: 'پلاس',
    ultra: 'اولترا',
};

const fa = (n: number) => n.toLocaleString('fa-IR');

function perDay(n: number): ComparisonCell {
    return { kind: 'value', label: `${fa(n)} بار / روز` };
}

function totalQuota(n: number): ComparisonCell {
    return { kind: 'value', label: `${fa(n)} بار / کل` };
}

function times(n: number): ComparisonCell {
    return { kind: 'value', label: `${fa(n)} بار` };
}

const UNLIMITED: ComparisonCell = { kind: 'unlimited' };
const DENIED: ComparisonCell = { kind: 'denied' };

export const PLAN_COMPARISON_ROWS: ComparisonRow[] = [
    {
        id: 'discovery',
        feature: 'کشف',
        cells: {
            free: perDay(50),
            pro: perDay(100),
            plus: perDay(150),
            ultra: perDay(200),
        },
    },
    {
        id: 'likes',
        feature: 'لایک',
        cells: {
            free: perDay(7),
            pro: perDay(30),
            plus: UNLIMITED,
            ultra: UNLIMITED,
        },
    },
    {
        id: 'notes',
        feature: 'یادداشت',
        cells: {
            free: DENIED,
            pro: DENIED,
            plus: perDay(2),
            ultra: perDay(5),
        },
    },
    {
        id: 'like_unlock',
        feature: 'آنلاک لایک',
        cells: {
            free: DENIED,
            pro: UNLIMITED,
            plus: UNLIMITED,
            ultra: UNLIMITED,
        },
    },
    {
        id: 'profile_view_unlock',
        feature: 'آنلاک بازدید',
        cells: {
            free: DENIED,
            pro: UNLIMITED,
            plus: UNLIMITED,
            ultra: UNLIMITED,
        },
    },
    {
        id: 'ai_match',
        feature: 'مچ AI',
        cells: {
            free: totalQuota(2),
            pro: totalQuota(10),
            plus: totalQuota(15),
            ultra: totalQuota(20),
        },
    },
    {
        id: 'boost',
        feature: 'بوست',
        cells: {
            free: DENIED,
            pro: DENIED,
            plus: DENIED,
            ultra: times(3),
        },
    },
];

export function comparisonCellDisplay(cell: ComparisonCell): string {
    if (cell.kind === 'denied') {
        return '—';
    }
    if (cell.kind === 'unlimited') {
        return 'نامحدود';
    }
    return cell.label ?? '—';
}

/** Short header names for the comparison table (avoid long API names crowding cells). */
export function shortPlanColumnName(code: PlanColumnCode, apiName?: string | null): string {
    if (apiName) {
        const trimmed = apiName.trim();
        if (trimmed.length <= 8) {
            return trimmed;
        }
    }
    return PLAN_COLUMN_FALLBACK_NAMES[code];
}
