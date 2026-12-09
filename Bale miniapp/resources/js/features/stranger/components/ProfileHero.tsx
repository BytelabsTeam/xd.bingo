import { useEffect, useMemo, useState } from 'react';
import { IconFlag } from '@/components/ui/AppIcon';
import { isPartnerAccountDeleted } from '@/platform/errors/partnerDeleted';
import { openReportModal } from '../controllers/profileController';
import type { ExtendedProfile } from '../state/strangerStore';
import { getDefaultAvatarUrl, getDeletedAvatarUrl } from '../helpers';
import { resolveProfilePhotoUrls } from '../helpers/profilePhotos';
import { PresenceIndicator } from './PresenceIndicator';
import { ProfilePhotoCarousel } from './ProfilePhotoCarousel';

interface ProfileHeroProps {
    profile: ExtendedProfile;
    isOwnProfile?: boolean;
    /** When true, show online / last-seen on the hero photo (never for own profile). */
    showPresence?: boolean;
    brutal?: boolean;
}

export function ProfileHero({
    profile,
    isOwnProfile = false,
    showPresence = false,
    brutal = false,
}: ProfileHeroProps) {
    const deleted = isPartnerAccountDeleted(profile.account_status);
    const defaultAvatar = deleted ? getDeletedAvatarUrl() : getDefaultAvatarUrl(profile.gender);
    const [avatarFailed, setAvatarFailed] = useState(false);
    const [photoIdx, setPhotoIdx] = useState(0);

    const photos = useMemo(() => {
        if (deleted) {
            return [getDeletedAvatarUrl() || defaultAvatar];
        }
        const urls = resolveProfilePhotoUrls(profile);
        if (avatarFailed && urls.length <= 1) {
            return [defaultAvatar];
        }

        return urls.length > 0 ? urls : [defaultAvatar];
    }, [profile, avatarFailed, defaultAvatar, deleted]);

    const photosKey = photos.join('|');

    useEffect(() => {
        setPhotoIdx(0);
        setAvatarFailed(false);
    }, [profile.user_id, photosKey]);

    const canReport = !isOwnProfile && !deleted && Boolean(profile.user_id);

    return (
        <div className={brutal ? 'pv-brutal__photo' : 'pv2-photo'}>
            <ProfilePhotoCarousel
                key={`${profile.user_id ?? 'me'}-${photosKey}`}
                photos={photos}
                alt={profile.display_name || ''}
                variant="hero"
                index={photoIdx}
                onIndexChange={setPhotoIdx}
                onImageError={() => {
                    if (!avatarFailed) {
                        setAvatarFailed(true);
                    }
                }}
            />
            {!brutal ? <div className="pv2-photo-fade" /> : null}
            {canReport ? (
                <div className={brutal ? 'pv-brutal__report' : 'pv2-photo-report-wrap'}>
                    <button
                        type="button"
                        className={brutal ? 'pv-brutal__report-btn' : 'pv2-photo-report-btn'}
                        aria-label="گزارش کاربر"
                        onClick={() => {
                            openReportModal({
                                userId: profile.user_id as number,
                                displayName: profile.display_name || 'کاربر',
                            });
                        }}
                    >
                        <IconFlag width={17} height={17} />
                    </button>
                </div>
            ) : null}
            {showPresence && !deleted ? (
                <PresenceIndicator
                    presence={profile.presence}
                    variant="corner"
                    className={brutal ? 'pv-brutal__presence' : 'pv2-photo-presence'}
                />
            ) : null}
        </div>
    );
}
