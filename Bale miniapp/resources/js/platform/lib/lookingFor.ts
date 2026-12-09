/**
 * Contract 7.1.0 — relationship intent (`users.looking_for`).
 * FA labels match Core release notes (profile edit has no options payload).
 */

export const LOOKING_FOR_VALUES = [
    'Marriage',
    'LongTerm',
    'ShortTerm',
    'Casual',
    'Friendship',
    'Undecided',
] as const;

export type LookingForValue = (typeof LOOKING_FOR_VALUES)[number];

export const LOOKING_FOR_OPTIONS: ReadonlyArray<{ value: LookingForValue; label: string }> = [
    { value: 'Marriage', label: 'ازدواج' },
    { value: 'LongTerm', label: 'یه رابطه طولانی مدت' },
    { value: 'ShortTerm', label: 'یه رابطه کوتاه مدت' },
    { value: 'Casual', label: 'صمیمیت بدون تعهد' },
    { value: 'Friendship', label: 'دوستی' },
    { value: 'Undecided', label: 'هنوز نمی‌دونم' },
];

const LOOKING_FOR_SET = new Set<string>(LOOKING_FOR_VALUES);

export function isLookingForValue(value: unknown): value is LookingForValue {
    return typeof value === 'string' && LOOKING_FOR_SET.has(value);
}

export function normalizeLookingFor(value: unknown): LookingForValue | null {
    if (value == null || value === '') {
        return null;
    }
    return isLookingForValue(value) ? value : null;
}

export function lookingForLabel(value: unknown): string | null {
    const normalized = normalizeLookingFor(value);
    if (!normalized) {
        return null;
    }
    return LOOKING_FOR_OPTIONS.find((opt) => opt.value === normalized)?.label ?? null;
}
