import type { ProfileMoreInfoOptions } from '@/platform/api/types';

/**
 * Contract 7.2.0 documented catalog (FA labels).
 * Prefer live `GET /profile/more-info/options`; use this only when the live
 * catalog fails (e.g. RPC path not yet allowlisted on Core).
 */
export const MORE_INFO_OPTIONS_FALLBACK: ProfileMoreInfoOptions = {
    education: {
        selection_mode: 'single',
        nullable: true,
        options: [
            { id: 'HighSchool', label: 'دیپلم / دبیرستان' },
            { id: 'TradeTechSchool', label: 'هنرستان / فنی‌حرفه‌ای' },
            { id: 'InCollege', label: 'در حال تحصیل دانشگاهی' },
            { id: 'UndergraduateDegree', label: 'کارشناسی' },
            { id: 'InGradSchool', label: 'در حال تحصیلات تکمیلی' },
            { id: 'GraduateDegree', label: 'کارشناسی ارشد' },
            { id: 'PhdOrHigher', label: 'دکترا یا بالاتر' },
        ],
    },
    exercise: {
        selection_mode: 'single',
        nullable: true,
        options: [
            { id: 'EveryDay', label: 'هر روز' },
            { id: 'Frequently', label: 'زیاد' },
            { id: 'Sometimes', label: 'گاهی' },
            { id: 'AlmostNever', label: 'تقریباً هیچ‌وقت' },
        ],
    },
    drinking: {
        selection_mode: 'single',
        nullable: true,
        options: [
            { id: 'Frequently', label: 'زیاد' },
            { id: 'Socially', label: 'در جمع' },
            { id: 'Rarely', label: 'به‌ندرت' },
            { id: 'Never', label: 'هرگز' },
            { id: 'Sober', label: 'هشیار / ترک‌کرده' },
        ],
    },
    smoking: {
        selection_mode: 'single',
        nullable: true,
        options: [
            { id: 'Socially', label: 'در جمع' },
            { id: 'Never', label: 'هرگز' },
            { id: 'Regularly', label: 'مرتب' },
        ],
    },
    text_fields: {
        job: { max_length: 20, nullable: true },
        field_of_study: { max_length: 20, nullable: true },
    },
};

function isEnumGroup(value: unknown): boolean {
    if (!value || typeof value !== 'object') {
        return false;
    }
    const group = value as Record<string, unknown>;
    return Array.isArray(group.options);
}

/** Accept bare catalog or `{ data: catalog }` envelopes from HTTP / RPC. */
export function normalizeMoreInfoOptions(raw: unknown): ProfileMoreInfoOptions {
    const root = raw && typeof raw === 'object' ? raw as Record<string, unknown> : {};
    const nested = root.data && typeof root.data === 'object'
        ? root.data as Record<string, unknown>
        : root;

    if (
        isEnumGroup(nested.education)
        && isEnumGroup(nested.exercise)
        && isEnumGroup(nested.drinking)
        && isEnumGroup(nested.smoking)
        && nested.text_fields
        && typeof nested.text_fields === 'object'
    ) {
        return nested as unknown as ProfileMoreInfoOptions;
    }

    throw new Error('کاتالوگ اطلاعات بیشتر نامعتبر بود.');
}
