import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const { getState, getTelegramViewerId } = vi.hoisted(() => ({
    getState: vi.fn(),
    getTelegramViewerId: vi.fn(() => 'viewer-1'),
}));

vi.mock('../state/strangerStore', () => ({
    useStrangerStore: { getState },
}));

vi.mock('@/platform/lib/viewerId', () => ({
    getTelegramViewerId: () => getTelegramViewerId(),
}));

function createMemoryStorage(): Storage {
    const map = new Map<string, string>();
    return {
        get length() {
            return map.size;
        },
        clear: () => map.clear(),
        getItem: (key: string) => map.get(key) ?? null,
        key: (index: number) => [...map.keys()][index] ?? null,
        removeItem: (key: string) => {
            map.delete(key);
        },
        setItem: (key: string, value: string) => {
            map.set(key, value);
        },
    };
}

function ensureDom(): void {
    if (typeof globalThis.requestAnimationFrame !== 'function') {
        vi.stubGlobal('requestAnimationFrame', (cb: FrameRequestCallback) => {
            cb(0);
            return 1;
        });
    }
    if (typeof globalThis.window === 'undefined') {
        vi.stubGlobal('window', globalThis);
    }
    if (typeof globalThis.setTimeout !== 'function') {
        // node has setTimeout; keep as-is
    }

    if (typeof document !== 'undefined' && document.body) {
        return;
    }

    const body = {
        children: [] as Array<{ className?: string; scrollTop?: number; remove?: () => void }>,
        appendChild(node: { className?: string; scrollTop?: number; remove?: () => void }) {
            this.children.push(node);
            node.remove = () => {
                const idx = this.children.indexOf(node);
                if (idx >= 0) this.children.splice(idx, 1);
            };
            return node;
        },
    };

    const doc = {
        body,
        createElement(_tag: string) {
            return {
                className: '',
                scrollTop: 0,
                remove() {
                    const idx = body.children.indexOf(this);
                    if (idx >= 0) body.children.splice(idx, 1);
                },
            };
        },
        querySelector(selector: string) {
            if (selector !== '.app-shell__content') {
                return null;
            }
            return body.children.find((child) => child.className === 'app-shell__content') ?? null;
        },
    };

    vi.stubGlobal('document', doc);
}

import {
    clearDiscoveryResumeIfPeriodEnded,
    getDiscoveryResumeTarget,
    isDiscoveryResumeExpiredByWallClock,
    isDiscoveryResumePeriodStale,
    resetDiscoveryScrollState,
    resetInMemoryDiscoveryResume,
    resolveDiscoveryCardResume,
    restoreGridDiscoveryScroll,
    saveDiscoveryCardResume,
    saveDiscoveryExhaustedResume,
    saveDiscoveryScrollIfActive,
    saveGridDiscoveryScroll,
    syncDiscoveryResumeExpiresAt,
} from './gridDiscoveryScroll';

describe('gridDiscoveryScroll', () => {
    let scroller: HTMLDivElement;
    let localStorageMock: Storage;

    beforeEach(() => {
        ensureDom();
        localStorageMock = createMemoryStorage();
        vi.stubGlobal('localStorage', localStorageMock);
        getTelegramViewerId.mockReturnValue('viewer-1');

        scroller = document.createElement('div') as HTMLDivElement;
        scroller.className = 'app-shell__content';
        Object.defineProperty(scroller, 'scrollTop', {
            writable: true,
            value: 0,
            configurable: true,
        });
        document.body.appendChild(scroller);
        resetDiscoveryScrollState();
        getState.mockReturnValue({
            currentScreen: 'users',
            activeBottomTab: 'discover',
            discoveryViewMode: 'grid',
            usersCurrentPage: 1,
            discoveryExpiresAt: '2099-01-01T00:00:00Z',
        });
    });

    afterEach(() => {
        scroller.remove();
        resetDiscoveryScrollState();
        vi.unstubAllGlobals();
        vi.useRealTimers();
    });

    it('saves and restores grid scroll when discover tab is active', () => {
        scroller.scrollTop = 420;
        saveDiscoveryScrollIfActive();
        scroller.scrollTop = 0;

        restoreGridDiscoveryScroll();

        expect(scroller.scrollTop).toBe(420);
    });

    it('does not save when not on discover tab', () => {
        getState.mockReturnValue({
            currentScreen: 'users',
            activeBottomTab: 'chats',
            discoveryViewMode: 'grid',
            usersCurrentPage: 1,
            discoveryExpiresAt: '2099-01-01T00:00:00Z',
        });
        scroller.scrollTop = 420;
        saveDiscoveryScrollIfActive();
        scroller.scrollTop = 0;

        getState.mockReturnValue({
            currentScreen: 'users',
            activeBottomTab: 'discover',
            discoveryViewMode: 'grid',
            usersCurrentPage: 1,
            discoveryExpiresAt: '2099-01-01T00:00:00Z',
        });
        restoreGridDiscoveryScroll();

        expect(scroller.scrollTop).toBe(0);
    });

    it('does not save in card view mode', () => {
        getState.mockReturnValue({
            currentScreen: 'users',
            activeBottomTab: 'discover',
            discoveryViewMode: 'card',
            usersCurrentPage: 1,
            discoveryExpiresAt: '2099-01-01T00:00:00Z',
        });
        scroller.scrollTop = 420;
        saveDiscoveryScrollIfActive();
        scroller.scrollTop = 0;

        getState.mockReturnValue({
            currentScreen: 'users',
            activeBottomTab: 'discover',
            discoveryViewMode: 'grid',
            usersCurrentPage: 1,
            discoveryExpiresAt: '2099-01-01T00:00:00Z',
        });
        restoreGridDiscoveryScroll();

        expect(scroller.scrollTop).toBe(0);
    });

    it('saveGridDiscoveryScroll always persists scrollTop', () => {
        scroller.scrollTop = 180;
        saveGridDiscoveryScroll();
        scroller.scrollTop = 0;

        restoreGridDiscoveryScroll();

        expect(scroller.scrollTop).toBe(180);
    });

    it('resumes the card reel at the last seen user after remount', () => {
        const users = [{ user_id: 11 }, { user_id: 22 }, { user_id: 33 }, { user_id: 44 }];
        saveDiscoveryCardResume(2, 33);

        expect(resolveDiscoveryCardResume(users, true)).toBe(2);
    });

    it('resumes by user id when the list order changes', () => {
        saveDiscoveryCardResume(1, 22);

        expect(resolveDiscoveryCardResume(
            [{ user_id: 22 }, { user_id: 33 }, { user_id: 11 }],
            true,
        )).toBe(0);
    });

    it('falls back to saved card index when the user is not loaded yet', () => {
        saveDiscoveryCardResume(3, 99);

        expect(resolveDiscoveryCardResume(
            [{ user_id: 11 }, { user_id: 22 }, { user_id: 33 }],
            true,
        )).toBe(2);
    });

    it('restores the end-of-list slide when exhausted', () => {
        saveDiscoveryExhaustedResume(3);

        expect(resolveDiscoveryCardResume(
            [{ user_id: 11 }, { user_id: 22 }, { user_id: 33 }],
            false,
        )).toBe(3);

        expect(getDiscoveryResumeTarget()?.listExhausted).toBe(true);
    });

    it('keeps exhausted resume across a cold mini app start within the same period', () => {
        getState.mockReturnValue({
            currentScreen: 'users',
            activeBottomTab: 'discover',
            discoveryViewMode: 'card',
            usersCurrentPage: 2,
            discoveryExpiresAt: '2099-06-01T12:00:00Z',
        });
        saveDiscoveryExhaustedResume(50);

        resetInMemoryDiscoveryResume();

        const resume = getDiscoveryResumeTarget();
        expect(resume?.listExhausted).toBe(true);
        expect(resume?.cardIndex).toBe(50);
        expect(resume?.discoveryExpiresAt).toBe('2099-06-01T12:00:00Z');
        expect(resolveDiscoveryCardResume(
            Array.from({ length: 50 }, (_, i) => ({ user_id: i + 1 })),
            false,
        )).toBe(50);
    });

    it('clears resume when saved Core expires_at has passed', () => {
        vi.useFakeTimers();
        vi.setSystemTime(new Date('2026-09-02T12:00:00Z'));

        getState.mockReturnValue({
            currentScreen: 'users',
            activeBottomTab: 'discover',
            discoveryViewMode: 'card',
            usersCurrentPage: 1,
            discoveryExpiresAt: '2026-09-02T11:00:00Z',
        });
        saveDiscoveryExhaustedResume(20);
        expect(isDiscoveryResumeExpiredByWallClock()).toBe(true);
        expect(clearDiscoveryResumeIfPeriodEnded()).toBe(true);
        expect(getDiscoveryResumeTarget()).toBeNull();
    });

    it('detects a new Core period via expires_at change', () => {
        getState.mockReturnValue({
            currentScreen: 'users',
            activeBottomTab: 'discover',
            discoveryViewMode: 'card',
            usersCurrentPage: 1,
            discoveryExpiresAt: '2099-01-01T00:30:00Z',
        });
        saveDiscoveryCardResume(4, 44);
        expect(isDiscoveryResumePeriodStale('2099-01-01T01:00:00Z')).toBe(true);
        expect(isDiscoveryResumePeriodStale('2099-01-01T00:30:00Z')).toBe(false);
    });

    it('syncDiscoveryResumeExpiresAt stores Core TTL without hardcoding duration', () => {
        saveDiscoveryCardResume(1, 11);
        syncDiscoveryResumeExpiresAt('2099-12-31T23:59:59Z');
        expect(getDiscoveryResumeTarget()?.discoveryExpiresAt).toBe('2099-12-31T23:59:59Z');
    });

    it('syncDiscoveryResumeExpiresAt clears TTL for active feed (null)', () => {
        saveDiscoveryCardResume(1, 11);
        syncDiscoveryResumeExpiresAt('2099-12-31T23:59:59Z');
        syncDiscoveryResumeExpiresAt(null);
        expect(getDiscoveryResumeTarget()?.discoveryExpiresAt).toBeNull();
        expect(isDiscoveryResumePeriodStale(null)).toBe(false);
        expect(isDiscoveryResumeExpiredByWallClock()).toBe(false);
    });

    it('does not wipe resume when active feed has null expires_at', () => {
        getState.mockReturnValue({
            currentScreen: 'users',
            activeBottomTab: 'discover',
            discoveryViewMode: 'card',
            usersCurrentPage: 1,
            discoveryExpiresAt: null,
        });
        saveDiscoveryCardResume(2, 33);
        expect(clearDiscoveryResumeIfPeriodEnded()).toBe(false);
        expect(getDiscoveryResumeTarget()?.cardUserId).toBe(33);
    });

    it('resets card resume together with grid scroll', () => {
        saveDiscoveryCardResume(4, 44);

        resetDiscoveryScrollState();

        expect(resolveDiscoveryCardResume(
            [{ user_id: 11 }, { user_id: 22 }, { user_id: 33 }, { user_id: 44 }],
            true,
        )).toBe(0);
    });

    it('restores card and grid position after a cold mini app start', () => {
        saveDiscoveryCardResume(2, 33);
        scroller.scrollTop = 520;
        saveGridDiscoveryScroll();

        resetInMemoryDiscoveryResume();
        scroller.scrollTop = 0;

        expect(resolveDiscoveryCardResume(
            [{ user_id: 11 }, { user_id: 22 }, { user_id: 33 }],
            true,
        )).toBe(2);

        restoreGridDiscoveryScroll();

        expect(scroller.scrollTop).toBe(520);
    });
});
