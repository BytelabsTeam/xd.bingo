import { isListPayloadExpired } from '@/platform/lib/listCache';
import { getTelegramViewerId } from '@/platform/lib/viewerId';
import { useStrangerStore } from '../state/strangerStore';
import { discoveryRailLength } from './discoveryRail';

const STORAGE_PREFIX = 'nahsenas_discovery_resume:';

export interface DiscoveryResumeSnapshot {
    gridScrollTop: number;
    cardIndex: number;
    cardUserId: number | null;
    usersLoadedPages: number;
    discoveryExpiresAt: string | null;
    /** True when the viewer reached the end-of-list exhausted slide. */
    listExhausted: boolean;
}

/** Scroll offset of `.app-shell__content` while browsing discovery grid. */
let savedGridScrollTop = 0;

/** Card/reel slide so returning to Discover continues from the last seen person. */
let savedCardIndex = 0;
let savedCardUserId: number | null = null;
let savedUsersLoadedPages = 1;
let savedDiscoveryExpiresAt: string | null = null;
let savedListExhausted = false;

/** Avoid re-reading localStorage for the same viewer in one session. */
let hydratedForViewer = '';

/** Pending restore re-applies — cleared on reset so timers cannot leak across tests/sessions. */
let restoreScrollTimerIds: number[] = [];

function resumeStorageKey(viewerId: string): string {
    return `${STORAGE_PREFIX}${viewerId}`;
}

function clearRestoreScrollTimers(): void {
    for (const id of restoreScrollTimerIds) {
        window.clearTimeout(id);
    }
    restoreScrollTimerIds = [];
}

function readPersistedResume(viewerId: string): DiscoveryResumeSnapshot | null {
    try {
        const raw = localStorage.getItem(resumeStorageKey(viewerId));
        if (!raw) {
            return null;
        }
        const parsed = JSON.parse(raw) as Partial<DiscoveryResumeSnapshot>;
        const cardIndex = Math.max(0, Number(parsed.cardIndex ?? 0));
        const cardUserId = typeof parsed.cardUserId === 'number' && parsed.cardUserId > 0
            ? parsed.cardUserId
            : null;
        // Legacy snapshots had no flag — treat null userId at a non-zero index as end slide.
        const listExhausted = typeof parsed.listExhausted === 'boolean'
            ? parsed.listExhausted
            : (cardUserId == null && cardIndex > 0);

        return {
            gridScrollTop: Math.max(0, Number(parsed.gridScrollTop ?? 0)),
            cardIndex,
            cardUserId,
            usersLoadedPages: Math.max(1, Number(parsed.usersLoadedPages ?? 1)),
            discoveryExpiresAt: typeof parsed.discoveryExpiresAt === 'string'
                ? parsed.discoveryExpiresAt
                : null,
            listExhausted,
        };
    } catch {
        return null;
    }
}

function writePersistedResume(viewerId: string): void {
    if (!viewerId) {
        return;
    }

    try {
        const payload: DiscoveryResumeSnapshot = {
            gridScrollTop: savedGridScrollTop,
            cardIndex: savedCardIndex,
            cardUserId: savedCardUserId,
            usersLoadedPages: savedUsersLoadedPages,
            discoveryExpiresAt: savedDiscoveryExpiresAt,
            listExhausted: savedListExhausted,
        };
        localStorage.setItem(resumeStorageKey(viewerId), JSON.stringify(payload));
    } catch {
        // localStorage may be unavailable in some WebView modes.
    }
}

function clearPersistedResume(viewerId: string): void {
    if (!viewerId) {
        return;
    }

    try {
        localStorage.removeItem(resumeStorageKey(viewerId));
    } catch {
        // ignore
    }
}

function captureResumeContextFromStore(): void {
    const store = useStrangerStore.getState();
    savedUsersLoadedPages = Math.max(1, store.usersCurrentPage || 1);
    // Contract 8.0.0: active feed null must clear a prior cooldown TTL from the snapshot.
    savedDiscoveryExpiresAt = store.discoveryExpiresAt;
}

function ensureHydratedFromStorage(): void {
    const viewerId = getTelegramViewerId();
    if (!viewerId) {
        return;
    }
    if (hydratedForViewer === viewerId) {
        return;
    }

    hydratedForViewer = viewerId;
    const snapshot = readPersistedResume(viewerId);
    if (!snapshot) {
        return;
    }

    savedGridScrollTop = snapshot.gridScrollTop;
    savedCardIndex = snapshot.cardIndex;
    savedCardUserId = snapshot.cardUserId;
    savedUsersLoadedPages = snapshot.usersLoadedPages;
    savedDiscoveryExpiresAt = snapshot.discoveryExpiresAt;
    savedListExhausted = snapshot.listExhausted;
}

function persistResumeSnapshot(): void {
    const viewerId = getTelegramViewerId();
    if (!viewerId) {
        return;
    }
    writePersistedResume(viewerId);
}

function flushDiscoveryResumeIfActive(): void {
    const store = useStrangerStore.getState();
    const onDiscover = store.currentScreen === 'users' && store.activeBottomTab === 'discover';

    if (onDiscover && store.discoveryViewMode === 'grid') {
        const scroller = getDiscoveryScroller();
        if (scroller) {
            savedGridScrollTop = scroller.scrollTop;
        }
    }

    if (onDiscover) {
        captureResumeContextFromStore();
    }

    persistResumeSnapshot();
}

function getDiscoveryScroller(): HTMLElement | null {
    return document.querySelector('.app-shell__content');
}

function isDiscoverTabActive(): boolean {
    const store = useStrangerStore.getState();
    return store.currentScreen === 'users' && store.activeBottomTab === 'discover';
}

function hasMeaningfulResumePosition(): boolean {
    return savedListExhausted
        || savedCardUserId != null
        || savedGridScrollTop > 0
        || savedCardIndex > 0;
}

/** Call before leaving discovery grid while content is still mounted. */
export function saveGridDiscoveryScroll(): void {
    const scroller = getDiscoveryScroller();
    if (scroller) {
        savedGridScrollTop = scroller.scrollTop;
        captureResumeContextFromStore();
        persistResumeSnapshot();
    }
}

/** Save grid scroll when leaving the discover tab or opening an overlay from it. */
export function saveDiscoveryScrollIfActive(): void {
    const store = useStrangerStore.getState();
    if (!isDiscoverTabActive() || store.discoveryViewMode !== 'grid') {
        return;
    }
    saveGridDiscoveryScroll();
}

/** Restore after returning to discovery grid. */
export function restoreGridDiscoveryScroll(): void {
    ensureHydratedFromStorage();

    const scroller = getDiscoveryScroller();
    if (!scroller || savedGridScrollTop <= 0 || !isDiscoverTabActive()) {
        return;
    }

    clearRestoreScrollTimers();
    const target = savedGridScrollTop;
    const apply = () => {
        scroller.scrollTop = target;
    };
    apply();
    // Content height may settle after tab/screen switch or list load — re-apply a few times.
    requestAnimationFrame(apply);
    restoreScrollTimerIds.push(
        window.setTimeout(apply, 0),
        window.setTimeout(apply, 120),
    );
}

export function resetDiscoveryScroller(): void {
    const scroller = getDiscoveryScroller();
    if (scroller) {
        scroller.scrollTop = 0;
    }
}

/** Remember the current card/reel person (and optional end-of-list slide). */
export function saveDiscoveryCardResume(
    index: number,
    userId: number | null,
    options?: { listExhausted?: boolean },
): void {
    savedCardIndex = Math.max(0, index);
    savedCardUserId = userId != null && userId > 0 ? userId : null;

    if (options?.listExhausted === true) {
        savedListExhausted = true;
        savedCardUserId = null;
    } else if (options?.listExhausted === false || savedCardUserId != null) {
        savedListExhausted = false;
    }

    captureResumeContextFromStore();
    persistResumeSnapshot();
}

/** Explicitly mark (or clear) the end-of-list CTA resume position. */
export function saveDiscoveryExhaustedResume(endIndex: number): void {
    saveDiscoveryCardResume(endIndex, null, { listExhausted: true });
}

/** Saved resume target after hydrating from storage (for list reload on cold start). */
export function getDiscoveryResumeTarget(): DiscoveryResumeSnapshot | null {
    ensureHydratedFromStorage();

    if (!hasMeaningfulResumePosition()) {
        return null;
    }

    return {
        gridScrollTop: savedGridScrollTop,
        cardIndex: savedCardIndex,
        cardUserId: savedCardUserId,
        usersLoadedPages: savedUsersLoadedPages,
        discoveryExpiresAt: savedDiscoveryExpiresAt,
        listExhausted: savedListExhausted,
    };
}

/**
 * True when the persisted resume belongs to a different cooldown TTL
 * than the one currently loaded (compare `expires_at` from Core).
 * Active feed (`expires_at: null`, contract 8.0.0) is never stale by TTL alone.
 */
export function isDiscoveryResumePeriodStale(currentExpiresAt: string | null): boolean {
    ensureHydratedFromStorage();
    if (!savedDiscoveryExpiresAt || !currentExpiresAt) {
        return false;
    }
    return savedDiscoveryExpiresAt !== currentExpiresAt;
}

/** True when the saved resume's cooldown `expires_at` is already in the past. */
export function isDiscoveryResumeExpiredByWallClock(): boolean {
    ensureHydratedFromStorage();
    if (!savedDiscoveryExpiresAt) {
        return false;
    }
    return isListPayloadExpired(savedDiscoveryExpiresAt);
}

/**
 * Drop card/grid resume when a saved cooldown `expires_at` has ended.
 * Returns true when a resume was cleared. Active-feed null TTL never clears.
 */
export function clearDiscoveryResumeIfPeriodEnded(): boolean {
    ensureHydratedFromStorage();
    if (!isDiscoveryResumeExpiredByWallClock()) {
        return false;
    }
    clearDiscoveryResumePosition();
    return true;
}

/**
 * Drop position after Core cooldown TTL changes or feed resets.
 * Keeps the prior expiry on the snapshot until the caller syncs it.
 */
export function clearDiscoveryResumePosition(): void {
    ensureHydratedFromStorage();
    savedGridScrollTop = 0;
    savedCardIndex = 0;
    savedCardUserId = null;
    savedUsersLoadedPages = 1;
    savedListExhausted = false;
    // Keep discoveryExpiresAt until sync — callers may still need the old value for comparison.
    persistResumeSnapshot();
}

/**
 * Align persisted resume TTL with Core `expires_at`.
 * Null clears a prior cooldown timestamp so active feed does not inherit a stale TTL.
 */
export function syncDiscoveryResumeExpiresAt(expiresAt: string | null): void {
    ensureHydratedFromStorage();
    savedDiscoveryExpiresAt = expiresAt;
    persistResumeSnapshot();
}

/**
 * Resume card/reel at the last seen person after a remount (profile, chat, tab).
 * Prefers the saved user id so a list refresh does not land on a different card.
 * When the list was exhausted, restores the end-of-list CTA slide.
 */
export function resolveDiscoveryCardResume(
    users: Array<{ user_id: number }>,
    canLoadMore: boolean,
): number {
    ensureHydratedFromStorage();

    const railLength = discoveryRailLength(users.length, canLoadMore);
    if (railLength <= 0) {
        return 0;
    }

    if (savedListExhausted && !canLoadMore && users.length > 0) {
        return users.length;
    }

    if (savedCardUserId != null) {
        const byId = users.findIndex((user) => user.user_id === savedCardUserId);
        if (byId >= 0) {
            return byId;
        }
        // Saved user may live on a page we have not reloaded yet — keep the index hint.
        return Math.min(savedCardIndex, railLength - 1);
    }

    return Math.min(savedCardIndex, railLength - 1);
}

/**
 * Persist discovery position when the mini app goes to background or is closed.
 * Call once from the stranger shell root.
 */
export function wireDiscoveryResumePersistence(): () => void {
    const onHide = () => {
        if (document.visibilityState !== 'hidden') {
            return;
        }
        flushDiscoveryResumeIfActive();
    };

    const onPageHide = () => {
        flushDiscoveryResumeIfActive();
    };

    const onBeforeUnload = () => {
        flushDiscoveryResumeIfActive();
    };

    document.addEventListener('visibilitychange', onHide);
    window.addEventListener('pagehide', onPageHide);
    window.addEventListener('beforeunload', onBeforeUnload);
    return () => {
        document.removeEventListener('visibilitychange', onHide);
        window.removeEventListener('pagehide', onPageHide);
        window.removeEventListener('beforeunload', onBeforeUnload);
    };
}

/** @internal Test helper and session reset hook. */
export function resetDiscoveryScrollState(): void {
    const viewerId = getTelegramViewerId();
    if (viewerId) {
        clearPersistedResume(viewerId);
    }

    resetInMemoryDiscoveryResume();
}

/** @internal Simulate a fresh JS session while keeping persisted resume data. */
export function resetInMemoryDiscoveryResume(): void {
    clearRestoreScrollTimers();
    savedGridScrollTop = 0;
    savedCardIndex = 0;
    savedCardUserId = null;
    savedUsersLoadedPages = 1;
    savedDiscoveryExpiresAt = null;
    savedListExhausted = false;
    hydratedForViewer = '';
}
