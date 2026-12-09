import { jalaaliMonthLength, toGregorian, toJalaali } from 'jalaali-js';

export type JalaliParts = { year: number; month: number; day: number };

const ISO_DATE_RE = /^\d{4}-\d{2}-\d{2}$/;

export const JALALI_MONTHS_FA = [
    'فروردین',
    'اردیبهشت',
    'خرداد',
    'تیر',
    'مرداد',
    'شهریور',
    'مهر',
    'آبان',
    'آذر',
    'دی',
    'بهمن',
    'اسفند',
] as const;

export const JALALI_MONTHS_EN = [
    'Farvardin',
    'Ordibehesht',
    'Khordad',
    'Tir',
    'Mordad',
    'Shahrivar',
    'Mehr',
    'Aban',
    'Azar',
    'Dey',
    'Bahman',
    'Esfand',
] as const;

export function todayUtcIsoDate(): string {
    const now = new Date();
    return formatUtcGregorian(now.getUTCFullYear(), now.getUTCMonth() + 1, now.getUTCDate());
}

export function formatUtcGregorian(year: number, month: number, day: number): string {
    return `${year}-${String(month).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
}

export function parseGregorianIso(iso: string): { year: number; month: number; day: number } | null {
    if (!ISO_DATE_RE.test(iso)) {
        return null;
    }
    const [year, month, day] = iso.split('-').map(Number);
    if (month < 1 || month > 12 || day < 1 || day > 31) {
        return null;
    }
    return { year, month, day };
}

export function gregorianIsoToJalali(iso: string): JalaliParts | null {
    const g = parseGregorianIso(iso);
    if (!g) {
        return null;
    }
    const { jy, jm, jd } = toJalaali(g.year, g.month, g.day);
    return { year: jy, month: jm, day: jd };
}

export function jalaliToGregorianIso(parts: JalaliParts): string {
    const { gy, gm, gd } = toGregorian(parts.year, parts.month, parts.day);
    return formatUtcGregorian(gy, gm, gd);
}

export function isGregorianIsoBeforeToday(iso: string): boolean {
    return iso < todayUtcIsoDate();
}

export function isGregorianIsoOnOrBeforeToday(iso: string): boolean {
    return iso <= todayUtcIsoDate();
}

export type JalaliDateConstraint = 'before-today' | 'today-or-before' | 'any';

export function isGregorianIsoAllowed(iso: string, constraint: JalaliDateConstraint): boolean {
    if (constraint === 'any') {
        return ISO_DATE_RE.test(iso);
    }
    if (constraint === 'today-or-before') {
        return isGregorianIsoOnOrBeforeToday(iso);
    }
    return isGregorianIsoBeforeToday(iso);
}

export function clampJalaliDay(parts: JalaliParts): JalaliParts {
    const maxDay = jalaaliMonthLength(parts.year, parts.month);
    return { ...parts, day: Math.min(parts.day, maxDay) };
}

export function defaultBirthDateJalaliDraft(): JalaliParts {
    const todayJalali = gregorianIsoToJalali(todayUtcIsoDate());
    if (!todayJalali) {
        return { year: 1370, month: 1, day: 1 };
    }
    return clampJalaliDay({ year: todayJalali.year - 25, month: 1, day: 1 });
}

export function jalaliYearRange(options?: { allowFuture?: boolean }): { minYear: number; maxYear: number } {
    const todayIso = todayUtcIsoDate();
    const todayJalali = gregorianIsoToJalali(todayIso);
    if (!todayJalali) {
        return { minYear: 1300, maxYear: options?.allowFuture ? 1410 : 1400 };
    }
    const g = parseGregorianIso(todayIso);
    if (!g) {
        return {
            minYear: todayJalali.year - 100,
            maxYear: options?.allowFuture ? todayJalali.year + 5 : todayJalali.year,
        };
    }
    const centuryAgoIso = formatUtcGregorian(g.year - 100, g.month, g.day);
    const centuryAgoJalali = gregorianIsoToJalali(centuryAgoIso);
    return {
        minYear: centuryAgoJalali?.year ?? todayJalali.year - 100,
        maxYear: options?.allowFuture ? todayJalali.year + 5 : todayJalali.year,
    };
}

export function parseDateTimeValue(value: string): { date: string; time: string } {
    if (!value) {
        return { date: '', time: '00:00' };
    }
    if (value.includes('T')) {
        const [datePart, timePart] = value.split('T');
        return { date: datePart.slice(0, 10), time: timePart.slice(0, 5) || '00:00' };
    }
    return { date: value.slice(0, 10), time: '00:00' };
}

export function combineDateAndTime(dateIso: string, time: string): string {
    return `${dateIso}T${time}`;
}

export function jalaliDaysInMonth(year: number, month: number): number {
    return jalaaliMonthLength(year, month);
}

export function formatJalaliParts(parts: JalaliParts, locale: string): string {
    const months = locale === 'fa' ? JALALI_MONTHS_FA : JALALI_MONTHS_EN;
    const monthName = months[parts.month - 1] ?? '';
    const digits = locale === 'fa' ? 'fa-IR' : 'en-US';
    const y = new Intl.NumberFormat(digits).format(parts.year);
    const d = new Intl.NumberFormat(digits).format(parts.day);
    return `${d} ${monthName} ${y}`;
}

export function formatGregorianIsoAsJalali(iso: string, locale: string): string | null {
    const parts = gregorianIsoToJalali(iso);
    if (!parts) {
        return null;
    }
    return formatJalaliParts(parts, locale);
}

export function formatPickerNumber(value: number, locale: string): string {
    return new Intl.NumberFormat(locale === 'fa' ? 'fa-IR' : 'en-US').format(value);
}
