import { MapPin } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { UserDisplayName } from '@/components/ui/verified-badge';
import { isVerifiedMember } from '@/lib/verification';
import { Skeleton } from '@/components/ui/skeleton';
import {
    genderLabelKey,
    publicProfileInitials,
    publicProfileLocation,
} from '@/lib/public-profile-display';
import { cn } from '@/lib/utils';
import type { PublicProfile } from '@/types/api';

interface PublicProfileBodyProps {
    profile?: PublicProfile | null;
    loading?: boolean;
    error?: boolean;
    fallbackInitial?: string;
    avatarSize?: 'md' | 'lg';
    showBio?: boolean;
    className?: string;
}

export function PublicProfileBody({
    profile,
    loading = false,
    error = false,
    fallbackInitial = '?',
    avatarSize = 'md',
    showBio = false,
    className,
}: PublicProfileBodyProps) {
    const { t } = useTranslation();

    if (loading) {
        return (
            <div className={cn('flex flex-col items-center text-center', className)}>
                <Skeleton
                    className={cn(
                        'rounded-full',
                        avatarSize === 'lg' ? 'h-24 w-24' : 'h-16 w-16',
                    )}
                />
                <Skeleton className="mt-4 h-6 w-36" />
                <Skeleton className="mt-3 h-5 w-48" />
                <Skeleton className="mt-4 h-16 w-full rounded-2xl" />
            </div>
        );
    }

    if (error || !profile) {
        return (
            <p className={cn('py-2 text-center text-sm text-muted-foreground', className)}>
                {t('common.error')}
            </p>
        );
    }

    const isVerified = isVerifiedMember(profile.verification_status);
    const initials = publicProfileInitials(profile, fallbackInitial);
    const location = publicProfileLocation(profile);
    const genderKey = genderLabelKey(profile.gender);
    const blurAvatar =
        profile.context === 'AiMatchList' &&
        profile.ai_match != null &&
        !profile.ai_match.photo_visible &&
        !profile.ai_match.unlocked;

    return (
        <div className={cn('flex flex-col items-center text-center', className)}>
            <Avatar
                className={cn(
                    'ring-4 ring-muted',
                    avatarSize === 'lg' ? 'h-24 w-24' : 'h-16 w-16',
                )}
            >
                {profile.avatar_url && (
                    <AvatarImage
                        src={profile.avatar_url}
                        alt=""
                        className={cn(blurAvatar && 'scale-110 blur-md')}
                    />
                )}
                <AvatarFallback
                    className={cn(
                        'bg-gradient-to-br from-brand/25 to-brand/5 font-semibold text-brand',
                        avatarSize === 'lg' ? 'text-3xl' : 'text-base',
                    )}
                >
                    {initials}
                </AvatarFallback>
            </Avatar>

            <UserDisplayName
                verified={isVerified}
                as="h3"
                className={cn(
                    'justify-center font-bold text-foreground',
                    avatarSize === 'lg' ? 'mt-4 text-xl' : 'mt-3 text-lg font-semibold',
                )}
            >
                {profile.display_name ?? t('discover.anonymousName')}
            </UserDisplayName>

            <div className="mt-2 flex flex-wrap justify-center gap-2">
                {profile.age !== null && (
                    <Badge variant="outline">{t('discover.age', { age: profile.age })}</Badge>
                )}
                {genderKey && <Badge variant="outline">{t(genderKey)}</Badge>}
            </div>

            {location && (
                <p className="mt-2 flex items-center justify-center gap-1 text-sm text-muted-foreground">
                    <MapPin className="h-3.5 w-3.5 shrink-0" />
                    {location}
                </p>
            )}

            {showBio && profile.bio && (
                <p className="mt-4 w-full rounded-xl bg-muted/50 p-4 text-start text-sm leading-relaxed text-muted-foreground">
                    {profile.bio}
                </p>
            )}

            {showBio && profile.self_text && (
                <div className="mt-3 w-full rounded-xl bg-muted/40 p-4 text-start">
                    <p className="text-xs font-medium uppercase tracking-wide text-muted-foreground">
                        {t('profile.selfText')}
                    </p>
                    <p className="mt-1 text-sm leading-relaxed text-muted-foreground">{profile.self_text}</p>
                </div>
            )}

            {showBio && profile.desired_text && (
                <div className="mt-3 w-full rounded-xl bg-muted/40 p-4 text-start">
                    <p className="text-xs font-medium uppercase tracking-wide text-muted-foreground">
                        {t('profile.desiredText')}
                    </p>
                    <p className="mt-1 text-sm leading-relaxed text-muted-foreground">{profile.desired_text}</p>
                </div>
            )}
        </div>
    );
}
