import { resolveCoreAssetUrl } from '@/platform/api/coreMappers';
import type { ProfilePhoto, UserProfile } from '@/platform/api/types';
import { getDefaultAvatarUrl } from '../helpers';

type LooseProfilePhoto = {
    url?: string | null;
    is_primary?: boolean;
    sort_order?: number;
};

export type PhotoResolvable = {
    primary_photo_url?: string | null;
    avatar_url?: string | null;
    photos?: Array<ProfilePhoto | LooseProfilePhoto> | null;
    gender?: string | null;
};

function resolvePhotoUrl(url: unknown): string | undefined {
    if (typeof url !== 'string' || !url.trim()) {
        return undefined;
    }

    return resolveCoreAssetUrl(url) ?? url;
}

export function sortPhotosForDisplay(photos: ProfilePhoto[]): ProfilePhoto[] {
    if (photos.length === 0) {
        return [];
    }

    const primary = photos.find((photo) => photo.is_primary);
    const rest = photos
        .filter((photo) => !photo.is_primary)
        .sort((a, b) => a.sort_order - b.sort_order);

    if (primary) {
        return [primary, ...rest];
    }

    return [...photos].sort((a, b) => a.sort_order - b.sort_order);
}

type PhotoSource = Pick<UserProfile, 'photos' | 'avatar_url' | 'gender'>;

function resolveLoosePhotoUrls(profile: PhotoResolvable): string[] {
    const preMapped = resolvePhotoUrl(profile.primary_photo_url);
    if (preMapped) {
        return [preMapped];
    }

    const photos = profile.photos ?? [];
    if (photos.length > 0) {
        const normalized = photos
            .map((photo, index) => ({
                id: index,
                url: resolvePhotoUrl(photo.url) ?? '',
                sort_order: photo.sort_order ?? index,
                is_primary: Boolean(photo.is_primary),
                face_detected: null,
                analysis_pending: false,
            }))
            .filter((photo): photo is ProfilePhoto => Boolean(photo.url));

        if (normalized.length > 0) {
            return sortPhotosForDisplay(normalized).map((photo) => photo.url);
        }
    }

    const avatar = resolvePhotoUrl(profile.avatar_url);
    if (avatar) {
        return [avatar];
    }

    return [];
}

export function resolveProfilePhotoUrls(profile: PhotoSource | PhotoResolvable): string[] {
    const photos = profile.photos ?? [];

    if (photos.length > 0 && photos.every((photo) => 'face_detected' in photo)) {
        const urls = sortPhotosForDisplay(photos as ProfilePhoto[])
            .map((photo) => resolvePhotoUrl(photo.url) ?? photo.url)
            .filter((url): url is string => Boolean(url));
        if (urls.length > 0) {
            return urls;
        }
        // Fall through when photos exist but every url is empty/invalid.
    }

    const looseUrls = resolveLoosePhotoUrls(profile);
    if (looseUrls.length > 0) {
        return looseUrls;
    }

    const fallback = resolvePhotoUrl(profile.avatar_url) || getDefaultAvatarUrl(profile.gender);

    return fallback ? [fallback] : [];
}

/**
 * Display URLs for discovery/profile carousels.
 * Always prefers a gender default avatar when urls are missing or the image failed to load.
 */
export function photosForDisplay(
    profile: PhotoSource | PhotoResolvable,
    options?: { imageFailed?: boolean },
): string[] {
    const defaultAvatar = getDefaultAvatarUrl(profile.gender);
    const urls = resolveProfilePhotoUrls(profile);

    if (options?.imageFailed && urls.length <= 1) {
        return defaultAvatar ? [defaultAvatar] : urls;
    }

    if (urls.length > 0) {
        return urls;
    }

    return defaultAvatar ? [defaultAvatar] : [];
}

export function hasMemberPhoto(profile: PhotoResolvable): boolean {
    if (typeof profile.primary_photo_url === 'string' && profile.primary_photo_url.trim()) {
        return true;
    }

    if (typeof profile.avatar_url === 'string' && profile.avatar_url.trim()) {
        return true;
    }

    return (profile.photos ?? []).some((photo) => typeof photo.url === 'string' && photo.url.trim());
}

export function resolvePrimaryPhotoUrl(profile: PhotoSource | PhotoResolvable): string {
    const urls = resolveProfilePhotoUrls(profile);

    return urls[0] || getDefaultAvatarUrl(profile.gender);
}

/** Bust browser/CDN cache when the same storage path is reused after a photo replace. */
export function withAssetCacheBust(url: string | null | undefined, bust: string | number): string | undefined {
    if (typeof url !== 'string' || !url.trim()) {
        return undefined;
    }

    try {
        const parsed = new URL(url, typeof window !== 'undefined' ? window.location.origin : 'https://local.invalid');
        parsed.searchParams.set('v', String(bust));
        // Keep absolute URLs absolute; relative ones stay path+query.
        if (/^https?:\/\//i.test(url)) {
            return parsed.toString();
        }
        return `${parsed.pathname}${parsed.search}${parsed.hash}`;
    } catch {
        const sep = url.includes('?') ? '&' : '?';
        return `${url}${sep}v=${encodeURIComponent(String(bust))}`;
    }
}

export function applyProfilePhotoCacheBust<T extends PhotoSource | PhotoResolvable>(
    profile: T,
    bust: string | number = Date.now(),
): T {
    const photos = profile.photos?.map((photo) => {
        const nextUrl = withAssetCacheBust(photo.url, bust);
        return nextUrl ? { ...photo, url: nextUrl } : photo;
    });
    const primary = photos?.find((photo) => Boolean(photo.is_primary)) || photos?.[0];
    const avatar = withAssetCacheBust(primary?.url || profile.avatar_url, bust)
        ?? profile.avatar_url;

    return {
        ...profile,
        ...(photos ? { photos } : {}),
        avatar_url: avatar,
    };
}
