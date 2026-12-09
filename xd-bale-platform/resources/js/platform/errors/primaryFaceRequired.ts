import { ApiError } from '@/platform/api/client';
import {
    isPrimaryFaceRequiredError,
    openPrimaryFaceRequiredModal,
} from '@/features/stranger/helpers/primaryFace';

export function isPrimaryFaceGateError(err: unknown): err is ApiError {
    return isPrimaryFaceRequiredError(err);
}

/**
 * Open the primary-face modal for Core `profile.primary_face_required`
 * (and the deprecated matching join code). Wired globally into the API client.
 */
export function handlePrimaryFaceRequired(err: unknown): void {
    if (!isPrimaryFaceGateError(err)) {
        return;
    }
    openPrimaryFaceRequiredModal();
}
