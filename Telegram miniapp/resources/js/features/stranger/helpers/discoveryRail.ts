/**
 * Discovery reel rail length: profile slides + optional end-of-list CTA slide.
 * End slide exists only when the list is non-empty and there is no next page.
 */
export function discoveryRailLength(usersCount: number, canLoadMore: boolean): number {
    if (usersCount <= 0) {
        return 0;
    }
    return canLoadMore ? usersCount : usersCount + 1;
}

/** True when `index` points at the virtual end-of-list CTA slide. */
export function isDiscoveryEndSlideIndex(
    index: number,
    usersCount: number,
    canLoadMore: boolean,
): boolean {
    return !canLoadMore && usersCount > 0 && index === usersCount;
}

/**
 * Prefetch next page when approaching the last real profiles (not the end CTA).
 * Mirrors CardDiscovery's `next >= len - 2` gate on profile slides only.
 */
export function shouldPrefetchDiscoveryPage(
    index: number,
    usersCount: number,
    canLoadMore: boolean,
): boolean {
    if (!canLoadMore || usersCount <= 0) {
        return false;
    }
    return index >= usersCount - 2;
}

/** Share of the discovery deck already passed (0–100). */
export function discoveryDeckProgressPercent(args: {
    currentIndex: number;
    totalCards: number;
    onEndSlide: boolean;
}): number {
    const { currentIndex, totalCards, onEndSlide } = args;
    if (totalCards <= 0) {
        return 0;
    }
    if (onEndSlide) {
        return 100;
    }
    const viewed = Math.max(0, Math.min(currentIndex, totalCards));
    return Math.min(100, Math.round((viewed / totalCards) * 100));
}
