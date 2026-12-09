/** Persian + English letters only (no spaces, digits, or symbols). Mirrors backend DisplayName. */
export const DISPLAY_NAME_PATTERN =
    /^[a-zA-Z\u0621-\u063A\u0641-\u064A\u067E\u0686\u0698\u06A9\u06AF\u06CC]+$/u;

export const DISPLAY_NAME_MIN_LENGTH = 3;
export const DISPLAY_NAME_MAX_LENGTH = 255;

export function isValidDisplayName(
    value: string,
    maxLength: number = DISPLAY_NAME_MAX_LENGTH,
): boolean {
    const length = [...value].length;
    if (length < DISPLAY_NAME_MIN_LENGTH || length > maxLength) {
        return false;
    }

    return DISPLAY_NAME_PATTERN.test(value);
}
