import { useEffect, useState } from 'react';
import type { UserListItem } from '@/platform/api/types';
import { photosForDisplay } from '../helpers/profilePhotos';
import {
    ProfilePhotoCarousel,
    type ProfilePhotoCarouselVariant,
} from './ProfilePhotoCarousel';

interface DiscoveryProfilePhotosProps {
    user: UserListItem;
    variant: ProfilePhotoCarouselVariant;
    index?: number;
    onIndexChange?: (index: number) => void;
    dragOffsetPx?: number;
    enableSwipe?: boolean;
    onDragEnd?: () => void;
}

/** Carousel with ProfileHero-style default-avatar fallback on missing/failed images. */
export function DiscoveryProfilePhotos({
    user,
    variant,
    index,
    onIndexChange,
    dragOffsetPx,
    enableSwipe,
    onDragEnd,
}: DiscoveryProfilePhotosProps) {
    const [imageFailed, setImageFailed] = useState(false);

    useEffect(() => {
        setImageFailed(false);
    }, [user.user_id]);

    const photos = photosForDisplay(user, { imageFailed });

    return (
        <ProfilePhotoCarousel
            photos={photos}
            alt={user.display_name || 'کاربر'}
            variant={variant}
            index={index}
            onIndexChange={onIndexChange}
            dragOffsetPx={dragOffsetPx}
            enableSwipe={enableSwipe}
            onDragEnd={onDragEnd}
            onImageError={() => {
                if (!imageFailed) {
                    setImageFailed(true);
                }
            }}
        />
    );
}
