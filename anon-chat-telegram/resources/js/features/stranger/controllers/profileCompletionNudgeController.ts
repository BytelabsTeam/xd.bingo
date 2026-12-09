import { getTelegramViewerId } from '@/platform/lib/viewerId';
import { useStrangerStore } from '../state/strangerStore';
import { openEditProfile } from './editProfileController';

const NUDGE_MAX_SHOWS = 3;
const STORAGE_PREFIX = 'nahsenas_profile_completion_nudge_';

function storageKey(userId: number): string {
    return `${STORAGE_PREFIX}${userId}`;
}

export function getProfileCompletionNudgeCount(userId: number): number {
    try {
        const raw = localStorage.getItem(storageKey(userId));
        const n = Number(raw ?? 0);
        return Number.isFinite(n) && n > 0 ? Math.floor(n) : 0;
    } catch {
        return 0;
    }
}

export function incrementProfileCompletionNudgeCount(userId: number): number {
    const next = Math.min(NUDGE_MAX_SHOWS, getProfileCompletionNudgeCount(userId) + 1);
    try {
        localStorage.setItem(storageKey(userId), String(next));
    } catch {
        // Ignore quota / private mode — still show this session.
    }
    return next;
}

/**
 * Show the profile-completion nudge up to 3 times per member
 * when Core `profile_completed` is false (contract 11.0.0+: discovery priority, no reward).
 */
export function maybeShowProfileCompletionNudge(): void {
    const store = useStrangerStore.getState();

    if (store.profileComplete || store.profileCompletionNudgeOpen) {
        return;
    }
    if (store.genderModalOpen || store.incompleteProfileOpen) {
        return;
    }
    if (store.currentScreen !== 'users') {
        return;
    }

    const userId = store.cachedProfile?.user_id ?? getTelegramViewerId();
    if (!userId || userId <= 0) {
        return;
    }

    if (getProfileCompletionNudgeCount(userId) >= NUDGE_MAX_SHOWS) {
        return;
    }

    incrementProfileCompletionNudgeCount(userId);
    store.setProfileCompletionNudgeOpen(true);
}

export function dismissProfileCompletionNudge(): void {
    useStrangerStore.getState().setProfileCompletionNudgeOpen(false);
}

export async function acceptProfileCompletionNudge(): Promise<void> {
    dismissProfileCompletionNudge();
    await openEditProfile();
}

/** Test-only helpers */
export function __resetNudgeCountForTests(userId: number): void {
    try {
        localStorage.removeItem(storageKey(userId));
    } catch {
        // no-op
    }
}

export { NUDGE_MAX_SHOWS };
