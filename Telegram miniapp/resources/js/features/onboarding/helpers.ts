import type {
    AiOnboardingAppearanceSelection,
    AiOnboardingMatchCandidate,
    AiOnboardingMatchPreview,
    AiOnboardingStatus,
} from '@/platform/api/types';

const PERSIAN_DIGITS = '۰۱۲۳۴۵۶۷۸۹';
export const MIN_AGE = 16;
export const MAX_AGE = 80;

/** Default wheel selection ≈ mid-20s when opening the birthday step. */
export const DEFAULT_BIRTH_AGE = 25;

export const JALALI_MONTH_NAMES = [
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

export type JalaliBirthParts = {
    year: number;
    month: number;
    day: number;
};

function toAsciiDigits(value: string): string {
    return value.replace(/[۰-۹]/g, (digit) => String(PERSIAN_DIGITS.indexOf(digit)));
}

export function toPersianDigits(value: string | number): string {
    return String(value).replace(/\d/g, (digit) => PERSIAN_DIGITS[Number(digit)] ?? digit);
}

/** Parses a numeric age from free text (Persian or ASCII digits). */
export function parseAgeInput(value: string): number | null {
    const digits = toAsciiDigits(value).replace(/\D/g, '');
    if (!digits) {
        return null;
    }

    const age = parseInt(digits, 10);
    return Number.isNaN(age) ? null : age;
}

export function isValidAge(age: number): boolean {
    return age >= MIN_AGE && age <= MAX_AGE;
}

/** Converts an age to a Gregorian Y-m-d birth_date for Core (today's month/day, N years ago). */
export function birthDateFromAge(age: number): string {
    const today = new Date();
    const year = today.getFullYear() - age;
    const month = String(today.getMonth() + 1).padStart(2, '0');
    const day = String(today.getDate()).padStart(2, '0');

    return `${year}-${month}-${day}`;
}

/** 33-year Jalali leap cycle used by Iranian civil calendar. */
export function isJalaliLeapYear(year: number): boolean {
    return [1, 5, 9, 13, 17, 22, 26, 30].includes(((year % 33) + 33) % 33);
}

export function daysInJalaliMonth(year: number, month: number): number {
    if (month < 1 || month > 12) {
        return 0;
    }
    if (month <= 6) {
        return 31;
    }
    if (month <= 11) {
        return 30;
    }
    return isJalaliLeapYear(year) ? 30 : 29;
}

export function clampJalaliDay(year: number, month: number, day: number): number {
    const max = daysInJalaliMonth(year, month);
    if (max <= 0) {
        return 1;
    }
    return Math.min(Math.max(1, day), max);
}

export function gregorianToJalali(gy: number, gm: number, gd: number): JalaliBirthParts {
    const gDaysInMonth = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];
    const gy2 = gm > 2 ? gy + 1 : gy;
    let days = 355666 + (365 * gy) + Math.floor((gy2 + 3) / 4)
        - Math.floor((gy2 + 99) / 100) + Math.floor((gy2 + 399) / 400)
        + gd + gDaysInMonth[gm - 1];
    let jy = -1595 + (33 * Math.floor(days / 12053));
    days %= 12053;
    jy += 4 * Math.floor(days / 1461);
    days %= 1461;
    if (days > 365) {
        jy += Math.floor((days - 1) / 365);
        days = (days - 1) % 365;
    }
    const jm = days < 186 ? 1 + Math.floor(days / 31) : 7 + Math.floor((days - 186) / 30);
    const jd = 1 + (days < 186 ? days % 31 : (days - 186) % 30);
    return { year: jy, month: jm, day: jd };
}

export function todayJalali(now: Date = new Date()): JalaliBirthParts {
    return gregorianToJalali(now.getFullYear(), now.getMonth() + 1, now.getDate());
}

export function ageFromJalaliBirth(parts: JalaliBirthParts, now: Date = new Date()): number {
    const today = todayJalali(now);
    let age = today.year - parts.year;
    if (parts.month > today.month || (parts.month === today.month && parts.day > today.day)) {
        age -= 1;
    }
    return Math.max(0, age);
}

export function isValidBirthParts(parts: JalaliBirthParts, now: Date = new Date()): boolean {
    const { year, month, day } = parts;
    if (!Number.isInteger(year) || !Number.isInteger(month) || !Number.isInteger(day)) {
        return false;
    }
    if (month < 1 || month > 12) {
        return false;
    }
    if (day < 1 || day > daysInJalaliMonth(year, month)) {
        return false;
    }
    return isValidAge(ageFromJalaliBirth(parts, now));
}

/** Years allowed on the wheel given today's Jalali date and the 16–80 age gate. */
export function jalaliBirthYearRange(now: Date = new Date()): { minYear: number; maxYear: number } {
    const today = todayJalali(now);
    return {
        minYear: today.year - MAX_AGE,
        maxYear: today.year - MIN_AGE,
    };
}

export function defaultJalaliBirthParts(now: Date = new Date()): JalaliBirthParts {
    const today = todayJalali(now);
    const year = today.year - DEFAULT_BIRTH_AGE;
    const month = today.month;
    const day = clampJalaliDay(year, month, today.day);
    return { year, month, day };
}

/** Chat echo label, e.g. «۱۵ مرداد ۱۳۸۶». */
export function formatJalaliBirthLabel(parts: JalaliBirthParts): string {
    const monthName = JALALI_MONTH_NAMES[parts.month - 1] ?? String(parts.month);
    return `${toPersianDigits(parts.day)} ${monthName} ${toPersianDigits(parts.year)}`;
}

/** How the footer should collect the member's next action — driven only by Core status fields. */
export type OnboardingInputMode =
    | 'quick_replies'
    | 'looking_for'
    | 'appearance_selection'
    | 'choice_options'
    | 'photo'
    | 'match_preview'
    | 'text'
    | 'waiting'
    | 'none';

/**
 * Resolves which input affordance to show from Core's `conversation_phase`,
 * `quick_replies`, `looking_for_options`, `appearance_selection`, `choice_options`,
 * and processing flags — never from the full `missing_requirements` backlog
 * (that lists all future gates, not the active step).
 */
export function resolveOnboardingInputMode(status: AiOnboardingStatus): OnboardingInputMode {
    if (isAutoProcessing(status)) {
        return 'waiting';
    }

    if ((status.quick_replies?.length ?? 0) > 0) {
        return 'quick_replies';
    }

    if (hasLookingForOptions(status)) {
        return 'looking_for';
    }

    if (hasAppearanceSelection(status)) {
        return 'appearance_selection';
    }

    if ((status.choice_options?.length ?? 0) > 0) {
        return 'choice_options';
    }

    if (status.conversation_phase === 'match_preview') {
        // If no_candidates, fall back to free-text for the one allowed turn
        if (status.match_preview?.feedback?.no_candidates) {
            return 'text';
        }
        return 'match_preview';
    }

    if (status.session_kind === 'tag_restart') {
        return 'text';
    }

    if (status.conversation_phase === 'photo') {
        return 'photo';
    }

    if (status.conversation_phase === 'confirm' && (status.missing_requirements?.length ?? 0) === 0) {
        return 'none';
    }

    return 'text';
}

/** True when Core is driving looking-for chips (contract 7.1.0). */
export function hasLookingForOptions(status: AiOnboardingStatus): boolean {
    const options = status.looking_for_options;
    return options != null
        && Array.isArray(options.options)
        && options.options.length > 0;
}

/** True when Core is driving deterministic Self Appearance chips (contract 5.29.0). */
export function hasAppearanceSelection(status: AiOnboardingStatus): boolean {
    const selection = status.appearance_selection;
    return selection != null
        && Array.isArray(selection.options)
        && selection.options.length > 0;
}

/** Whether the current chip selection satisfies Core's min/max for the group. */
export function isAppearanceSelectionValid(
    selection: AiOnboardingAppearanceSelection,
    selectedIds: number[],
): boolean {
    const count = selectedIds.length;
    const min = Math.max(0, Number(selection.min_selections) || 0);
    const max = Math.max(min, Number(selection.max_selections) || min);
    return count >= min && count <= max;
}

/** Whether a looking-for pick satisfies Core's single-select rules. */
export function isLookingForSelectionValid(
    options: NonNullable<AiOnboardingStatus['looking_for_options']>,
    selectedId: string | null,
): boolean {
    if (!selectedId) {
        return false;
    }
    const count = 1;
    const min = Math.max(0, Number(options.min_selections) || 0);
    const max = Math.max(min, Number(options.max_selections) || min);
    if (count < min || count > max) {
        return false;
    }
    return options.options.some((opt) => opt.id === selectedId);
}

/** Chat echo for an appearance submit — selected labels in option order. */
export function assembleAppearanceEcho(
    selection: AiOnboardingAppearanceSelection,
    selectedIds: number[],
): string {
    const selected = new Set(selectedIds);
    return selection.options
        .filter((opt) => selected.has(opt.own_tag_id))
        .map((opt) => opt.label.trim())
        .filter((label) => label !== '')
        .join('، ');
}

/** Chat echo for a looking-for submit — selected option label. */
export function assembleLookingForEcho(
    options: NonNullable<AiOnboardingStatus['looking_for_options']>,
    selectedId: string,
): string {
    const match = options.options.find((opt) => opt.id === selectedId);
    return match?.label.trim() || selectedId;
}

/**
 * Builds the multiline `/messages` body for choice_options turns:
 * selected labels (in option order), then optional custom text last.
 */
export function assembleChoiceMessage(
    options: { id: string; label: string }[],
    selectedIds: string[],
    customText: string,
): string {
    const selected = new Set(selectedIds);
    const lines = options
        .filter((opt) => selected.has(opt.id))
        .map((opt) => opt.label.trim())
        .filter((label) => label !== '');

    const custom = customText.trim();
    if (custom !== '') {
        lines.push(custom);
    }

    return lines.join('\n');
}

/**
 * Pure continue/ack tokens that must not close a tag_collection turn.
 * Multiline chip bodies are never treated as acks.
 */
export function isGenericTagAck(message: string): boolean {
    const normalized = message.trim().toLowerCase();
    if (!normalized || normalized.includes('\n')) {
        return false;
    }

    const stripped = normalized.replace(/[.!؟?،,\s]+$/u, '');
    if (!stripped) {
        return false;
    }

    return [
        'باشه',
        'باشهه',
        'ok',
        'okay',
        'sure',
        'alright',
        'fine',
        'got it',
        'بله',
        'خیر',
        'آره',
        'اره',
        'آری',
        'درسته',
        'درست',
        'نه',
        'yes',
        'no',
        'y',
        'n',
    ].includes(stripped);
}

/** Core signals an automatic, integrator-free step is running — poll, don't prompt. */
export function isAutoProcessing(status: AiOnboardingStatus): boolean {
    if (status.conversation_phase === 'behavior_synthesis') {
        return true;
    }

    if (status.behavior_synthesis_pending || status.profile_text_synthesis_pending) {
        return true;
    }

    return (status.photos ?? []).some((photo) => photo.is_primary && photo.analysis_pending);
}

/**
 * True during the final wrap-up — Core is synthesising the member's behaviour
 * profile (and AI profile texts) right before onboarding completes. This is the
 * moment the finalizing outro (analysing → searching → preparing) should take
 * over the screen. Deliberately excludes mid-flow photo analysis (which also
 * auto-processes).
 */
export function isFinalizing(status: AiOnboardingStatus): boolean {
    return status.conversation_phase === 'behavior_synthesis'
        || status.behavior_synthesis_pending === true
        || status.profile_text_synthesis_pending === true;
}

export function isReadyToComplete(status: AiOnboardingStatus): boolean {
    if (status.onboarding_completed) {
        return false;
    }

    if ((status.missing_requirements?.length ?? 0) > 0) {
        return false;
    }

    if ((status.messages?.length ?? 0) === 0) {
        return false;
    }

    if (isMatchPreviewPending(status)) {
        return false;
    }

    if (isAutoProcessing(status)) {
        return false;
    }

    return true;
}

/** True while the member still has unrated match-preview candidates. */
export function isMatchPreviewPending(status: AiOnboardingStatus): boolean {
    if (status.conversation_phase !== 'match_preview') {
        return false;
    }

    const feedback = status.match_preview?.feedback;
    if (!feedback || feedback.no_candidates) {
        return false;
    }

    if ((status.missing_requirements ?? []).includes('match_feedback')) {
        return true;
    }

    return !feedback.completed;
}

/**
 * Core sometimes returns only `match_preview.feedback` after /match-feedback,
 * omitting the candidates array. Keep the previous list so the next card can render.
 */
export function mergeOnboardingStatus(
    previous: AiOnboardingStatus | null,
    incoming: AiOnboardingStatus,
): AiOnboardingStatus {
    if (!previous?.match_preview || !incoming.match_preview) {
        return incoming;
    }

    const prevMp = previous.match_preview;
    const nextMp = incoming.match_preview;

    const mergedCandidates =
        (nextMp.candidates?.length ?? 0) > 0
            ? nextMp.candidates
            : prevMp.candidates;

    const mergedMatchPreview: AiOnboardingMatchPreview = {
        estimate: nextMp.estimate ?? prevMp.estimate,
        candidates: mergedCandidates,
        feedback: nextMp.feedback ?? prevMp.feedback,
    };

    return {
        ...incoming,
        match_preview: mergedMatchPreview,
    };
}

/** Returns the next unrated candidate in the match preview, or null if all rated / no candidates. */
export function nextMatchCandidate(status: AiOnboardingStatus): AiOnboardingMatchCandidate | null {
    if (!status.match_preview || status.match_preview.feedback?.no_candidates) {
        return null;
    }
    const { candidates, feedback } = status.match_preview;
    // current_index is the 0-based index of the next candidate to rate (from Core)
    const currentIndex = feedback?.current_index ?? 0;
    return candidates[currentIndex] ?? null;
}

/** True while the photo step is active and Core still allows skip (always false on 7.3.0). */
export function isPhotoStepSkippable(_status: AiOnboardingStatus): boolean {
    return false;
}

/** Core's `ai_onboarding_max_photos` default when status/gallery has not returned a cap yet. */
export const DEFAULT_MAX_PROFILE_PHOTOS = 6;

/** Resolves Core's gallery cap; falls back to the product default (6). */
export function resolveMaxProfilePhotos(
    ...candidates: Array<number | null | undefined>
): number {
    for (const value of candidates) {
        const n = Number(value);
        if (Number.isFinite(n) && n >= 1) {
            return Math.floor(n);
        }
    }

    return DEFAULT_MAX_PROFILE_PHOTOS;
}

/** Brutal onboarding composer placeholder from Core phase. */
export function resolveOnboardingPlaceholder(phase: string | null | undefined): string {
    if (phase === 'base_data_display_name') {
        return 'اسمت رو بنویس...';
    }
    if (phase === 'base_data_birth_date') {
        return 'سنت رو بنویس...';
    }
    if (phase === 'base_data_gender') {
        return 'جنسیتت رو بنویس...';
    }
    return 'پیامت رو بنویس...';
}
