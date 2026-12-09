import { beforeEach, describe, expect, it, vi } from 'vitest';
import {
    fetchProfilePhotos,
    uploadPrimaryProfilePhoto,
    uploadProfilePhotos,
} from './profilePhotoController';

const apiGet = vi.fn();
const apiUploadForm = vi.fn();

vi.mock('@/platform/api/client', () => ({
    apiGet: (...args: unknown[]) => apiGet(...args),
    apiUploadForm: (...args: unknown[]) => apiUploadForm(...args),
    apiDelete: vi.fn(),
    apiPost: vi.fn(),
    apiRequest: vi.fn(),
}));

describe('profilePhotoController gallery mapping', () => {
    beforeEach(() => {
        apiGet.mockReset();
        apiUploadForm.mockReset();
    });

    it('maps primary_face_ready from a gallery payload', async () => {
        apiGet.mockResolvedValueOnce({
            photos: [
                { id: 1, url: 'https://cdn.test/a.jpg', sort_order: 0, is_primary: true, face_detected: true },
            ],
            max_photos: 6,
            primary_face_ready: true,
        });

        const gallery = await fetchProfilePhotos();

        expect(gallery.primary_face_ready).toBe(true);
        expect(gallery.max_profile_photos).toBe(6);
        expect(gallery.photos?.[0]?.is_primary).toBe(true);
    });

    it('infers ready from a primary row when Core omits the flag', async () => {
        apiGet.mockResolvedValueOnce({
            photos: [
                { id: 2, url: 'https://cdn.test/b.jpg', sort_order: 0, is_primary: true, face_detected: true },
            ],
        });

        await expect(fetchProfilePhotos()).resolves.toMatchObject({ primary_face_ready: true });
    });

    it('uploads the primary photo to /profile/photos/primary', async () => {
        apiUploadForm.mockResolvedValueOnce({
            photos: [{ id: 9, url: 'p.jpg', is_primary: true, face_detected: true }],
            primary_face_ready: true,
        });
        const file = new File(['bytes'], 'face.jpg', { type: 'image/jpeg' });

        const gallery = await uploadPrimaryProfilePhoto(file);

        expect(apiUploadForm).toHaveBeenCalledWith(
            '/profile/photos/primary',
            expect.any(FormData),
        );
        const form = apiUploadForm.mock.calls[0]?.[1] as FormData;
        expect(form.get('photo')).toBe(file);
        expect(gallery.primary_face_ready).toBe(true);
    });

    it('uploads secondaries to /profile/photos without a primary flag', async () => {
        apiUploadForm.mockResolvedValueOnce({
            photos: [{ id: 3, url: 's.jpg', is_primary: false, face_detected: false }],
            primary_face_ready: false,
        });
        const file = new File(['bytes'], 'side.jpg', { type: 'image/jpeg' });

        const gallery = await uploadProfilePhotos([file]);

        expect(apiUploadForm).toHaveBeenCalledWith(
            '/profile/photos',
            expect.any(FormData),
        );
        const form = apiUploadForm.mock.calls[0]?.[1] as FormData;
        expect(form.getAll('photos[]')).toEqual([file]);
        expect(gallery.primary_face_ready).toBe(false);
    });
});
