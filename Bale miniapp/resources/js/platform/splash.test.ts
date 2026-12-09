import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { completeSplashWork, hideXdSplash, setSplashProgress } from './splash';

function stubAnimationFrame(): void {
    let nowMs = 0;
    vi.stubGlobal('performance', {
        now: () => nowMs,
    });
    vi.stubGlobal('requestAnimationFrame', (cb: FrameRequestCallback) => {
        return window.setTimeout(() => {
            nowMs += 16;
            cb(nowMs);
        }, 16) as unknown as number;
    });
    vi.stubGlobal('cancelAnimationFrame', (id: number) => {
        window.clearTimeout(id as unknown as ReturnType<typeof setTimeout>);
    });
}

function mountSplash(width = '8%'): void {
    document.body.innerHTML = `
        <div id="xd-splash" class="xd-splash" aria-label="در حال بارگذاری">
            <div class="xd-splash__track" dir="ltr">
                <div id="xd-splash-bar" class="xd-splash__bar" style="width: ${width}"></div>
            </div>
            <p id="xd-splash-status">در حال بارگذاری</p>
        </div>
    `;
}

function barWidth(): number {
    return Number.parseFloat(document.getElementById('xd-splash-bar')?.style.width ?? '0');
}

describe('setSplashProgress', () => {
    beforeEach(() => {
        vi.useFakeTimers();
        stubAnimationFrame();
        mountSplash();
    });

    afterEach(() => {
        document.body.innerHTML = '';
        vi.useRealTimers();
        vi.unstubAllGlobals();
    });

    it('updates status labels without changing the bar', () => {
        setSplashProgress(2);
        expect(document.getElementById('xd-splash-status')?.textContent).toBe('XD داره همه‌چیز رو آماده می‌کنه…');
        expect(document.getElementById('xd-splash')?.getAttribute('aria-label')).toBe('XD داره همه‌چیز رو آماده می‌کنه…');
        expect(document.getElementById('xd-splash-bar')?.style.width).toBe('8%');

        setSplashProgress(3);
        expect(document.getElementById('xd-splash-status')?.textContent).toBe('XD کاربرهای جدید پیدا کرد…');
        expect(document.getElementById('xd-splash-bar')?.style.width).toBe('8%');

        setSplashProgress(4);
        expect(document.getElementById('xd-splash-status')?.textContent).toBe('به ورژن جدید خوش اومدی');
    });

    it('no-ops when splash DOM is missing', () => {
        document.body.innerHTML = '';
        expect(() => setSplashProgress(2)).not.toThrow();
    });
});

describe('completeSplashWork', () => {
    beforeEach(() => {
        vi.useFakeTimers();
        stubAnimationFrame();
        mountSplash();
        // Clear leftover module work state from prior tests via hide cycle.
        hideXdSplash();
        vi.advanceTimersByTime(320);
        mountSplash();
    });

    afterEach(() => {
        document.body.innerHTML = '';
        vi.useRealTimers();
        vi.unstubAllGlobals();
    });

    it('advances the bar by real step weights and tweens with easing', () => {
        completeSplashWork('auth'); // +25 → 8 + 0.92*25 = 31

        vi.advanceTimersByTime(160);
        const mid = barWidth();
        expect(mid).toBeGreaterThan(8);
        expect(mid).toBeLessThan(31);

        vi.advanceTimersByTime(520);
        expect(barWidth()).toBeCloseTo(31, 5);

        completeSplashWork('auth'); // idempotent
        vi.advanceTimersByTime(600);
        expect(barWidth()).toBeCloseTo(31, 5);

        completeSplashWork('realtime'); // +20 → 45 → 8 + 41.4 = 49.4
        vi.advanceTimersByTime(600);
        expect(barWidth()).toBeCloseTo(49.4, 5);
    });

    it('counts bootstrap slices separately up to five', () => {
        for (let i = 0; i < 5; i += 1) {
            completeSplashWork('bootstrap_slice');
        }
        completeSplashWork('bootstrap_slice'); // ignored

        vi.advanceTimersByTime(600);
        // 5 * 8 = 40 → 8 + 36.8 = 44.8
        expect(barWidth()).toBeCloseTo(44.8, 5);
    });

    it('reaches 100% after all weighted steps complete', () => {
        completeSplashWork('auth');
        completeSplashWork('realtime');
        completeSplashWork('rpc_ready');
        for (let i = 0; i < 5; i += 1) {
            completeSplashWork('bootstrap_slice');
        }

        vi.advanceTimersByTime(600);
        expect(barWidth()).toBe(100);
    });
});

describe('hideXdSplash', () => {
    beforeEach(() => {
        vi.useFakeTimers();
        stubAnimationFrame();
        mountSplash('26%');
    });

    afterEach(() => {
        document.body.innerHTML = '';
        vi.useRealTimers();
        vi.unstubAllGlobals();
    });

    it('snaps bar to 100%, fades, then removes the splash node', () => {
        hideXdSplash();
        const splash = document.getElementById('xd-splash');
        expect(splash?.classList.contains('xd-splash--hide')).toBe(true);
        expect(document.getElementById('xd-splash-bar')?.style.width).toBe('100%');
        vi.advanceTimersByTime(320);
        expect(document.getElementById('xd-splash')).toBeNull();
    });
});
