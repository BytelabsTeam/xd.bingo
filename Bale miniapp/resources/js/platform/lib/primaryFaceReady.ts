import type { ProfilePhoto } from '@/platform/api/types';

export const PRIMARY_FACE_REQUIRED_CODE = 'profile.primary_face_required';
export const DEPRECATED_MATCHING_PHOTO_FACE_REQUIRED = 'matching.photo_face_required';
export const PRIMARY_PHOTO_NOT_DELETABLE_CODE = 'profile.primary_photo_not_deletable';
export const PRIMARY_REQUIRES_FACE_CODE = 'profile.primary_requires_face';
export const NO_FACE_DETECTED_CODE = 'profile.no_face_detected';
export const ONBOARDING_PHOTO_NOT_SKIPPABLE_CODE = 'onboarding.photo_not_skippable';

export function isPrimaryFaceRequiredCode(code: string | null | undefined): boolean {
    return code === PRIMARY_FACE_REQUIRED_CODE
        || code === DEPRECATED_MATCHING_PHOTO_FACE_REQUIRED;
}

/**
 * Contract 7.3.0: ready iff Core says so, otherwise a primary row exists
 * whose face_detected is not false (true, or null when the face gate is off).
 */
export function resolvePrimaryFaceReady(
    explicit: unknown,
    photos?: Array<Pick<ProfilePhoto, 'is_primary' | 'face_detected'>> | null,
): boolean {
    if (typeof explicit === 'boolean') {
        return explicit;
    }
    const primary = photos?.find((photo) => photo.is_primary);
    if (!primary) {
        return false;
    }
    return primary.face_detected !== false;
}
