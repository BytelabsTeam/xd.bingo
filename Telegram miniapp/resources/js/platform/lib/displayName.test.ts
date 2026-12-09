import { describe, expect, it } from 'vitest';
import {
    DISPLAY_NAME_LETTERS_ONLY_MESSAGE,
    DISPLAY_NAME_MIN_LENGTH_MESSAGE,
    usableDisplayName,
    validateDisplayName,
} from './displayName';

describe('validateDisplayName', () => {
    it('accepts Persian and English letters of length >= 3', () => {
        expect(validateDisplayName('سارا')).toEqual({ ok: true, value: 'سارا' });
        expect(validateDisplayName('Ali')).toEqual({ ok: true, value: 'Ali' });
        expect(validateDisplayName('  Hassan  ')).toEqual({ ok: true, value: 'Hassan' });
        expect(validateDisplayName('علی')).toEqual({ ok: true, value: 'علی' });
    });

    it('rejects short names', () => {
        expect(validateDisplayName('اب')).toEqual({
            ok: false,
            message: DISPLAY_NAME_MIN_LENGTH_MESSAGE,
        });
        expect(validateDisplayName('Ab')).toEqual({
            ok: false,
            message: DISPLAY_NAME_MIN_LENGTH_MESSAGE,
        });
    });

    it('rejects spaces, punctuation, digits, and mixed junk', () => {
        expect(validateDisplayName('علی رضا').message).toBe(DISPLAY_NAME_LETTERS_ONLY_MESSAGE);
        expect(validateDisplayName('Ali.Reza').message).toBe(DISPLAY_NAME_LETTERS_ONLY_MESSAGE);
        expect(validateDisplayName('Ali_Reza').message).toBe(DISPLAY_NAME_LETTERS_ONLY_MESSAGE);
        expect(validateDisplayName('Ali123').message).toBe(DISPLAY_NAME_LETTERS_ONLY_MESSAGE);
        expect(validateDisplayName('سارا!').message).toBe(DISPLAY_NAME_LETTERS_ONLY_MESSAGE);
        expect(validateDisplayName('می\u200cخواهم').message).toBe(DISPLAY_NAME_LETTERS_ONLY_MESSAGE);
        expect(validateDisplayName('Sara😊').message).toBe(DISPLAY_NAME_LETTERS_ONLY_MESSAGE);
    });

    it('usableDisplayName returns null for invalid telegram names', () => {
        expect(usableDisplayName('John Doe')).toBeNull();
        expect(usableDisplayName('Jo')).toBeNull();
        expect(usableDisplayName('سارا')).toBe('سارا');
    });
});
