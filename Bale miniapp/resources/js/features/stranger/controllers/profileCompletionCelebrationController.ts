import { getTelegramViewerId } from '@/platform/lib/viewerId';
import { meetsProfileCompletionV2 } from '../helpers/profileFillProgress';
import { useStrangerStore } from '../state/strangerStore';

/** Bumped so a false early celebration under the old v1 heuristic can still fire once for v2. */
const STORAGE_PREFIX = 'nahsenas_profile_complete_celebration_v2_';
export const PROFILE_COMPLETE_CELEBRATION_MS = 3800;

function storageKey(userId: number): string {
    return `${STORAGE_PREFIX}${userId}`;
}

export function hasShownProfileCompleteCelebration(userId: number): boolean {
    try {
        return localStorage.getItem(storageKey(userId)) === '1';
    } catch {
        return false;
    }
}

export function markProfileCompleteCelebrationShown(userId: number): void {
    try {
        localStorage.setItem(storageKey(userId), '1');
    } catch {
        // Ignore quota / private mode.
    }
}

function resolveUserId(): number | null {
    const store = useStrangerStore.getState();
    const fromProfile = store.cachedProfile?.user_id;
    if (typeof fromProfile === 'number' && fromProfile > 0) {
        return fromProfile;
    }
    const fromViewer = Number(getTelegramViewerId());
    if (Number.isFinite(fromViewer) && fromViewer > 0) {
        return Math.floor(fromViewer);
    }
    return null;
}

/**
 * Show the one-time completion celebration when the member first becomes
 * profile-complete (incomplete → complete). Never repeats after localStorage mark.
 */
export function maybeShowProfileCompleteCelebration(wasComplete: boolean, nowComplete: boolean): boolean {
    // Incomplete → complete only. Also require local v2 checklist so a Core v1
    // false-positive (`profile_completed` after height + one tag) cannot celebrate.
    if (wasComplete || !nowComplete) {
        return false;
    }

    const store = useStrangerStore.getState();
    if (!meetsProfileCompletionV2(store.cachedProfile)) {
        return false;
    }

    const userId = resolveUserId();
    if (userId == null) {
        return false;
    }

    if (hasShownProfileCompleteCelebration(userId)) {
        return false;
    }

    markProfileCompleteCelebrationShown(userId);

    store.setProfileCompletionNudgeOpen(false);
    store.setIncompleteProfileOpen(false);
    store.setProfileCompleteCelebrationOpen(true);
    return true;
}

export function dismissProfileCompleteCelebration(): void {
    useStrangerStore.getState().setProfileCompleteCelebrationOpen(false);
}

/** Test-only helpers */
export function __resetCelebrationForTests(userId: number): void {
    try {
        localStorage.removeItem(storageKey(userId));
    } catch {
        // no-op
    }
}
