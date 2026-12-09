import type { UserProfile } from '@/platform/api/types';

const HANDOFF_PREFIX = 'nahsenas_profile_handoff:';

export const POST_ONBOARDING_KEY = 'nahsenas_post_onboarding';

export const TAG_RESTART_COMPLETE_KEY = 'nahsenas_tag_restart_complete';

export const TAG_RESTART_SESSION_KEY = 'ai_ob_tag_restart';

function handoffKey(viewerId: string): string {
    return `${HANDOFF_PREFIX}${viewerId}`;
}

/** True when stranger-chat is booting right after onboarding completion. */
export function isPostOnboardingHandoff(): boolean {
    return sessionStorage.getItem(POST_ONBOARDING_KEY) === '1';
}

export function setPostOnboardingHandoff(): void {
    sessionStorage.setItem(POST_ONBOARDING_KEY, '1');
}

export function clearPostOnboardingHandoff(): void {
    sessionStorage.removeItem(POST_ONBOARDING_KEY);
}

/** True when stranger-chat should open own profile after tag-restart completion. */
export function isTagRestartCompleteHandoff(): boolean {
    return sessionStorage.getItem(TAG_RESTART_COMPLETE_KEY) === '1';
}

export function setTagRestartCompleteHandoff(): void {
    sessionStorage.setItem(TAG_RESTART_COMPLETE_KEY, '1');
}

export function clearTagRestartCompleteHandoff(): void {
    sessionStorage.removeItem(TAG_RESTART_COMPLETE_KEY);
}

export function isTagRestartSessionActive(): boolean {
    return sessionStorage.getItem(TAG_RESTART_SESSION_KEY) === '1';
}

export function setTagRestartSessionActive(): void {
    sessionStorage.setItem(TAG_RESTART_SESSION_KEY, '1');
}

export function clearTagRestartSessionActive(): void {
    sessionStorage.removeItem(TAG_RESTART_SESSION_KEY);
}

export function saveProfileHandoff(viewerId: string, profile: UserProfile): void {
    if (!viewerId || !profile.user_id) {
        return;
    }

    try {
        sessionStorage.setItem(handoffKey(viewerId), JSON.stringify(profile));
    } catch {
        // Best-effort — quota or private mode should not block the redirect.
    }
}

export function readProfileHandoff(viewerId: string): UserProfile | null {
    if (!viewerId) {
        return null;
    }

    try {
        const raw = sessionStorage.getItem(handoffKey(viewerId));
        if (!raw) {
            return null;
        }

        const parsed = JSON.parse(raw) as UserProfile;
        return parsed?.user_id ? parsed : null;
    } catch {
        return null;
    }
}

export function clearProfileHandoff(viewerId: string): void {
    if (!viewerId) {
        return;
    }

    sessionStorage.removeItem(handoffKey(viewerId));
}
