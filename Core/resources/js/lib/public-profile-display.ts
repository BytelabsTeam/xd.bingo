import type { Gender, PublicProfile } from '@/types/api';

export function publicProfileInitials(profile: PublicProfile | null | undefined, fallback = '?'): string {
    const name = profile?.display_name?.trim();
    if (!name) return fallback.charAt(0).toUpperCase() || '?';
    return name.slice(0, 2).toUpperCase();
}

export function publicProfileLocation(profile: PublicProfile): string | null {
    if (profile.city && profile.province) {
        return `${profile.province}، ${profile.city}`;
    }
    return profile.city ?? profile.province ?? null;
}

export function genderLabelKey(gender: Gender | null): string | null {
    if (!gender) return null;
    switch (gender) {
        case 'Male':
            return 'onboarding.male';
        case 'Female':
            return 'onboarding.female';
        case 'Other':
            return 'onboarding.other';
        default:
            return null;
    }
}
