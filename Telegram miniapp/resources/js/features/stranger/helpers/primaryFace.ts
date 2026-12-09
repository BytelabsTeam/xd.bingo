import { ApiError } from '@/platform/api/client';
import { errorCode } from '@/platform/errors/userError';
import {
    isPrimaryFaceRequiredCode,
    resolvePrimaryFaceReady,
} from '@/platform/lib/primaryFaceReady';
import { useStrangerStore } from '../state/strangerStore';

export {
    DEPRECATED_MATCHING_PHOTO_FACE_REQUIRED,
    NO_FACE_DETECTED_CODE,
    ONBOARDING_PHOTO_NOT_SKIPPABLE_CODE,
    PRIMARY_FACE_REQUIRED_CODE,
    PRIMARY_PHOTO_NOT_DELETABLE_CODE,
    PRIMARY_REQUIRES_FACE_CODE,
    isPrimaryFaceRequiredCode,
    resolvePrimaryFaceReady,
} from '@/platform/lib/primaryFaceReady';

export function isPrimaryFaceRequiredError(err: unknown): boolean {
    return isPrimaryFaceRequiredCode(errorCode(err))
        || (err instanceof ApiError && isPrimaryFaceRequiredCode(err.code));
}

export function openPrimaryFaceRequiredModal(): void {
    useStrangerStore.getState().setPrimaryFaceRequiredOpen(true);
}

export function closePrimaryFaceRequiredModal(): void {
    useStrangerStore.getState().setPrimaryFaceRequiredOpen(false);
}

/** Soft-gate social actions. Returns true when the member may proceed. */
export function requirePrimaryFaceReady(): boolean {
    const store = useStrangerStore.getState();
    if (store.primaryFaceReady) {
        return true;
    }
    store.setPrimaryFaceRequiredOpen(true);
    return false;
}
