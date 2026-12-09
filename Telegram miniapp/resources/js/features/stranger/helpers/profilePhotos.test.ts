import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type { ProfilePhoto } from '@/platform/api/types';
import {
    applyProfilePhotoCacheBust,
    hasMemberPhoto,
    photosForDisplay,
    resolvePrimaryPhotoUrl,
    resolveProfilePhotoUrls,
    sortPhotosForDisplay,
    withAssetCacheBust,
} from './profilePhotos';

describe('sortPhotosForDisplay', () => {
    it('puts primary photo first then sort_order', () => {
        const photos: ProfilePhoto[] = [
            { id: 2, url: 'b.jpg', sort_order: 1, is_primary: false, face_detected: true, analysis_pending: false },
            { id: 1, url: 'a.jpg', sort_order: 0, is_primary: true, face_detected: true, analysis_pending: false },
            { id: 3, url: 'c.jpg', sort_order: 2, is_primary: false, face_detected: true, analysis_pending: false },
        ];

        const sorted = sortPhotosForDisplay(photos);

        expect(sorted.map((p) => p.id)).toEqual([1, 2, 3]);
    });
});

describe('resolveProfilePhotoUrls', () => {
    it('returns ordered photo urls when photos exist', () => {
        const urls = resolveProfilePhotoUrls({
            photos: [
                { id: 2, url: 'https://example.com/b.jpg', sort_order: 1, is_primary: false, face_detected: true, analysis_pending: false },
                { id: 1, url: 'https://example.com/a.jpg', sort_order: 0, is_primary: true, face_detected: true, analysis_pending: false },
            ],
        });

        expect(urls).toEqual(['https://example.com/a.jpg', 'https://example.com/b.jpg']);
    });

    it('falls back to avatar_url when photos are empty', () => {
        const urls = resolveProfilePhotoUrls({
            avatar_url: 'https://example.com/avatar.jpg',
            gender: 'female',
        });

        expect(urls).toEqual(['https://example.com/avatar.jpg']);
    });

    it('falls through to avatar when face_detected photos have empty urls', () => {
        const urls = resolveProfilePhotoUrls({
            photos: [
                {
                    id: 1,
                    url: '',
                    sort_order: 0,
                    is_primary: true,
                    face_detected: true,
                    analysis_pending: false,
                },
            ],
            avatar_url: 'https://example.com/avatar.jpg',
        });

        expect(urls).toEqual(['https://example.com/avatar.jpg']);
    });
});

describe('photosForDisplay', () => {
    beforeEach(() => {
        vi.stubGlobal('window', {
            __MINIAPP_CONFIG__: {
                defaultAvatarUrl: 'https://cdn.example/default.png',
                defaultMaleAvatarUrl: 'https://cdn.example/male.png',
                defaultFemaleAvatarUrl: 'https://cdn.example/female.png',
                appDebug: false,
                telegramMock: true,
                devUserId: '1',
            },
        });
    });

    afterEach(() => {
        vi.unstubAllGlobals();
    });

    it('uses gender default when no photos or avatar', () => {
        expect(photosForDisplay({ gender: 'female' })).toEqual(['https://cdn.example/female.png']);
    });

    it('swaps to default when imageFailed and only one url', () => {
        expect(photosForDisplay(
            { avatar_url: 'https://example.com/broken.jpg', gender: 'male' },
            { imageFailed: true },
        )).toEqual(['https://cdn.example/male.png']);
    });

    it('keeps gallery urls when imageFailed but multiple photos', () => {
        const urls = photosForDisplay(
            {
                photos: [
                    { id: 1, url: 'https://example.com/a.jpg', sort_order: 0, is_primary: true, face_detected: true, analysis_pending: false },
                    { id: 2, url: 'https://example.com/b.jpg', sort_order: 1, is_primary: false, face_detected: true, analysis_pending: false },
                ],
                gender: 'female',
            },
            { imageFailed: true },
        );

        expect(urls).toEqual(['https://example.com/a.jpg', 'https://example.com/b.jpg']);
    });
});

describe('hasMemberPhoto', () => {
    it('returns true when avatar_url is present', () => {
        expect(hasMemberPhoto({ avatar_url: 'https://example.com/avatar.jpg' })).toBe(true);
    });

    it('returns true when photos array has urls', () => {
        expect(hasMemberPhoto({
            photos: [{ url: 'https://example.com/photo.jpg' }],
        })).toBe(true);
    });

    it('returns false when only gender is present', () => {
        expect(hasMemberPhoto({ gender: 'female' })).toBe(false);
    });
});

describe('resolvePrimaryPhotoUrl', () => {
    it('returns the first display url', () => {
        expect(resolvePrimaryPhotoUrl({
            photos: [
                { id: 1, url: 'https://example.com/main.jpg', sort_order: 0, is_primary: true, face_detected: true, analysis_pending: false },
            ],
        })).toBe('https://example.com/main.jpg');
    });

    it('prefers avatar_url when core sends no photos array', () => {
        expect(resolvePrimaryPhotoUrl({
            avatar_url: 'https://example.com/avatar.jpg',
            gender: 'male',
        })).toBe('https://example.com/avatar.jpg');
    });

    it('uses primary_photo_url when already mapped by the platform api', () => {
        expect(resolvePrimaryPhotoUrl({
            primary_photo_url: 'https://example.com/mapped.jpg',
            avatar_url: 'https://example.com/avatar.jpg',
        })).toBe('https://example.com/mapped.jpg');
    });
});

describe('withAssetCacheBust / applyProfilePhotoCacheBust', () => {
    it('appends a version query param to absolute urls', () => {
        expect(withAssetCacheBust('https://example.com/a.jpg', 42)).toBe('https://example.com/a.jpg?v=42');
        expect(withAssetCacheBust('https://example.com/a.jpg?x=1', 42)).toBe('https://example.com/a.jpg?x=1&v=42');
    });

    it('rewrites avatar and photo urls together', () => {
        const next = applyProfilePhotoCacheBust(
            {
                avatar_url: 'https://example.com/old.jpg',
                photos: [
                    {
                        id: 1,
                        url: 'https://example.com/a.jpg',
                        sort_order: 0,
                        is_primary: true,
                        face_detected: true,
                        analysis_pending: false,
                    },
                ],
            },
            99,
        );

        expect(next.photos?.[0]?.url).toBe('https://example.com/a.jpg?v=99');
        expect(next.avatar_url).toBe('https://example.com/a.jpg?v=99');
    });
});
