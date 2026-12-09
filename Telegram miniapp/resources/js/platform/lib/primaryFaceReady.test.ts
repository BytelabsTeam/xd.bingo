import { describe, expect, it } from 'vitest';
import {
    isPrimaryFaceRequiredCode,
    resolvePrimaryFaceReady,
    PRIMARY_FACE_REQUIRED_CODE,
    DEPRECATED_MATCHING_PHOTO_FACE_REQUIRED,
} from './primaryFaceReady';

describe('resolvePrimaryFaceReady', () => {
    it('trusts an explicit Core boolean', () => {
        expect(resolvePrimaryFaceReady(true)).toBe(true);
        expect(resolvePrimaryFaceReady(false, [
            { is_primary: true, face_detected: true },
        ])).toBe(false);
    });

    it('is true when a primary exists and face_detected is not false', () => {
        expect(resolvePrimaryFaceReady(undefined, [
            { is_primary: true, face_detected: true },
        ])).toBe(true);
        expect(resolvePrimaryFaceReady(undefined, [
            { is_primary: true, face_detected: null },
        ])).toBe(true);
    });

    it('is false without a primary or when the primary has no face', () => {
        expect(resolvePrimaryFaceReady(undefined, [])).toBe(false);
        expect(resolvePrimaryFaceReady(undefined, [
            { is_primary: false, face_detected: true },
        ])).toBe(false);
        expect(resolvePrimaryFaceReady(undefined, [
            { is_primary: true, face_detected: false },
        ])).toBe(false);
    });
});

describe('isPrimaryFaceRequiredCode', () => {
    it('matches the current and deprecated Core codes', () => {
        expect(isPrimaryFaceRequiredCode(PRIMARY_FACE_REQUIRED_CODE)).toBe(true);
        expect(isPrimaryFaceRequiredCode(DEPRECATED_MATCHING_PHOTO_FACE_REQUIRED)).toBe(true);
        expect(isPrimaryFaceRequiredCode('plan.access_denied')).toBe(false);
    });
});
