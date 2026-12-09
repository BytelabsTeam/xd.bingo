import { describe, expect, it } from 'vitest';
import {
    isLookingForValue,
    lookingForLabel,
    normalizeLookingFor,
} from './lookingFor';

describe('lookingFor helpers', () => {
    it('accepts only the six Core enum ids', () => {
        expect(isLookingForValue('LongTerm')).toBe(true);
        expect(isLookingForValue('Marriage')).toBe(true);
        expect(isLookingForValue('nope')).toBe(false);
        expect(isLookingForValue(null)).toBe(false);
    });

    it('normalizes unknown / empty to null', () => {
        expect(normalizeLookingFor('Friendship')).toBe('Friendship');
        expect(normalizeLookingFor('')).toBeNull();
        expect(normalizeLookingFor(null)).toBeNull();
        expect(normalizeLookingFor('Other')).toBeNull();
    });

    it('returns FA labels from the release table', () => {
        expect(lookingForLabel('Casual')).toBe('صمیمیت بدون تعهد');
        expect(lookingForLabel('Undecided')).toBe('هنوز نمی‌دونم');
        expect(lookingForLabel(null)).toBeNull();
    });
});
