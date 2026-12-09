import { apiDelete, apiGet, apiPost, apiRequest, apiUploadForm } from '@/platform/api/client';
import { mapProfilePhotos } from '@/platform/api/coreMappers';
import type { ProfilePhoto } from '@/platform/api/types';
import { DEFAULT_MAX_PROFILE_PHOTOS, resolveMaxProfilePhotos } from '@/features/onboarding/helpers';
import { resolvePrimaryFaceReady } from '@/platform/lib/primaryFaceReady';

export interface ProfilePhotoGalleryResponse {
    photos?: ProfilePhoto[];
    max_profile_photos?: number;
    primary_face_ready?: boolean;
}

function mapGallery(response: unknown): ProfilePhotoGalleryResponse {
    if (Array.isArray(response)) {
        const photos = mapProfilePhotos(response);
        return {
            photos,
            max_profile_photos: DEFAULT_MAX_PROFILE_PHOTOS,
            primary_face_ready: resolvePrimaryFaceReady(undefined, photos),
        };
    }
    const raw = (response && typeof response === 'object'
        ? response
        : {}) as Record<string, unknown>;
    const photos = mapProfilePhotos(raw.photos);
    return {
        photos,
        max_profile_photos: resolveMaxProfilePhotos(
            raw.max_photos as number | undefined,
            raw.max_profile_photos as number | undefined,
        ),
        primary_face_ready: resolvePrimaryFaceReady(raw.primary_face_ready, photos),
    };
}

export async function fetchProfilePhotos(): Promise<ProfilePhotoGalleryResponse> {
    const raw = await apiGet<Record<string, unknown>>('/profile/photos');
    return mapGallery(raw);
}

/** Secondary gallery photos only — Core 7.3.0 never face-gates this path. */
export async function uploadProfilePhotos(
    files: File[],
): Promise<ProfilePhotoGalleryResponse> {
    const form = new FormData();
    for (const file of files) {
        form.append('photos[]', file);
    }

    const raw = await apiUploadForm<Record<string, unknown>>('/profile/photos', form);
    return mapGallery(raw);
}

/** Create or replace the primary photo (face required when the Core gate is on). */
export async function uploadPrimaryProfilePhoto(file: File): Promise<ProfilePhotoGalleryResponse> {
    const form = new FormData();
    form.append('photo', file);

    const raw = await apiUploadForm<Record<string, unknown>>('/profile/photos/primary', form);
    return mapGallery(raw);
}

export async function deleteProfilePhoto(photoId: number): Promise<ProfilePhotoGalleryResponse> {
    const raw = await apiDelete<Record<string, unknown>>(`/profile/photos/${photoId}`);
    return mapGallery(raw);
}

export async function setProfilePrimaryPhoto(photoId: number): Promise<ProfilePhotoGalleryResponse> {
    const raw = await apiPost<Record<string, unknown>>(`/profile/photos/${photoId}/primary`);
    return mapGallery(raw);
}

export async function reorderProfilePhotos(order: number[]): Promise<ProfilePhotoGalleryResponse> {
    const raw = await apiRequest<Record<string, unknown>>('/profile/photos/reorder', {
        method: 'PUT',
        body: JSON.stringify({ order }),
    });
    return mapGallery(raw);
}
