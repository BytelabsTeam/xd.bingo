/**
 * Display-name rules shared by onboarding + edit profile.
 * Letters only: Latin A–Z / a–z and Persian/Arabic letter forms — no spaces,
 * digits, punctuation, ZWNJ, or diacritics.
 */
const DISPLAY_NAME_LETTERS_PATTERN =
    /^[A-Za-z\u0621-\u063A\u0641-\u064A\u067E\u0686\u0698\u06A9\u06AF\u06CC]+$/u;

export const DISPLAY_NAME_MIN_LENGTH = 3;
export const DISPLAY_NAME_MAX_LENGTH = 64;

export const DISPLAY_NAME_MIN_LENGTH_MESSAGE = 'نام باید حداقل ۳ حرف باشد.';
export const DISPLAY_NAME_LETTERS_ONLY_MESSAGE =
    'باید فقط شامل حروف انگلیسی یا فارسی باشه هیچ چیز دیگه‌ای نمی‌تونه اضافه کنه';
export const DISPLAY_NAME_MAX_LENGTH_MESSAGE = 'نام نباید بیشتر از ۶۴ حرف باشد.';

export type DisplayNameValidation =
    | { ok: true; value: string }
    | { ok: false; message: string };

export function validateDisplayName(raw: string): DisplayNameValidation {
    const value = raw.trim();

    if (value.length < DISPLAY_NAME_MIN_LENGTH) {
        return { ok: false, message: DISPLAY_NAME_MIN_LENGTH_MESSAGE };
    }

    if (value.length > DISPLAY_NAME_MAX_LENGTH) {
        return { ok: false, message: DISPLAY_NAME_MAX_LENGTH_MESSAGE };
    }

    if (!DISPLAY_NAME_LETTERS_PATTERN.test(value)) {
        return { ok: false, message: DISPLAY_NAME_LETTERS_ONLY_MESSAGE };
    }

    return { ok: true, value };
}

export function isValidDisplayName(raw: string): boolean {
    return validateDisplayName(raw).ok;
}

/** Error copy for invalid names; fallback min-length text when currently valid (hidden by CSS). */
export function displayNameErrorMessage(raw: string): string {
    const result = validateDisplayName(raw);
    return result.ok ? DISPLAY_NAME_MIN_LENGTH_MESSAGE : result.message;
}

/** Telegram first name usable as display_name (min length + letters-only). */
export function usableDisplayName(raw: string | null | undefined): string | null {
    if (!raw) {
        return null;
    }
    const result = validateDisplayName(raw);
    return result.ok ? result.value : null;
}
