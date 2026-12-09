const SPLASH_HIDE_MS = 320;
const SPLASH_TWEEN_MS = 520;
const SPLASH_START_PERCENT = 8;
const SPLASH_END_PERCENT = 100;
const BOOTSTRAP_SLICE_COUNT = 5;

export type SplashStage = 1 | 2 | 3 | 4;

/** Weighted cold-start steps that move the splash bar. Discovery loads later, on the Explore tab. */
export type SplashWorkStep = 'auth' | 'realtime' | 'rpc_ready' | 'bootstrap_slice';

import { XD_LOADING_STAGE_LINES } from '@/platform/xdLoadingCopy';

const SPLASH_STAGE_LABELS: Record<SplashStage, string> = XD_LOADING_STAGE_LINES;

const SPLASH_STEP_WEIGHT: Record<Exclude<SplashWorkStep, 'bootstrap_slice'>, number> = {
    auth: 25,
    realtime: 20,
    rpc_ready: 15,
};

const SPLASH_SLICE_WEIGHT = 8; // ×5 slices = 40 → total 100 with other steps

let displayedPercent = SPLASH_START_PERCENT;
let tweenFrom = displayedPercent;
let tweenTo = displayedPercent;
let tweenStartMs = 0;
let tweenFrame = 0;

const completedOnce: Record<Exclude<SplashWorkStep, 'bootstrap_slice'>, boolean> = {
    auth: false,
    realtime: false,
    rpc_ready: false,
};

let completedSlices = 0;

function easeOutCubic(t: number): number {
    return 1 - (1 - t) ** 3;
}

function cancelSplashTween(): void {
    if (tweenFrame) {
        window.cancelAnimationFrame(tweenFrame);
        tweenFrame = 0;
    }
}

function applyBarWidth(percent: number): void {
    const bar = document.getElementById('xd-splash-bar');
    if (!bar) {
        return;
    }
    bar.style.width = `${percent}%`;
}

function readBarPercent(): number | null {
    const bar = document.getElementById('xd-splash-bar');
    if (!bar) {
        return null;
    }
    const parsed = Number.parseFloat(bar.style.width);
    return Number.isFinite(parsed) ? parsed : null;
}

function tickSplashTween(now: number): void {
    const bar = document.getElementById('xd-splash-bar');
    if (!bar) {
        tweenFrame = 0;
        return;
    }

    const t = Math.min(1, (now - tweenStartMs) / SPLASH_TWEEN_MS);
    displayedPercent = tweenFrom + (tweenTo - tweenFrom) * easeOutCubic(t);
    applyBarWidth(displayedPercent);

    if (t < 1) {
        tweenFrame = window.requestAnimationFrame(tickSplashTween);
        return;
    }

    displayedPercent = tweenTo;
    applyBarWidth(displayedPercent);
    tweenFrame = 0;
}

function tweenSplashBarTo(percent: number): void {
    cancelSplashTween();
    // Prefer live DOM width so a remount / test fixture isn't stuck on stale module state.
    tweenFrom = readBarPercent() ?? displayedPercent;
    displayedPercent = tweenFrom;
    tweenTo = percent;
    tweenStartMs = performance.now();
    tweenFrame = window.requestAnimationFrame(tickSplashTween);
}

function completedWeight(): number {
    let weight = 0;
    for (const step of Object.keys(SPLASH_STEP_WEIGHT) as Array<keyof typeof SPLASH_STEP_WEIGHT>) {
        if (completedOnce[step]) {
            weight += SPLASH_STEP_WEIGHT[step];
        }
    }
    weight += Math.min(completedSlices, BOOTSTRAP_SLICE_COUNT) * SPLASH_SLICE_WEIGHT;
    return weight;
}

function percentFromWeight(weight: number): number {
    const clamped = Math.max(0, Math.min(100, weight));
    return SPLASH_START_PERCENT
        + ((SPLASH_END_PERCENT - SPLASH_START_PERCENT) * clamped) / 100;
}

function syncSplashBarFromWork(): void {
    const splash = document.getElementById('xd-splash');
    if (!splash) {
        return;
    }
    tweenSplashBarTo(percentFromWeight(completedWeight()));
}

function resetSplashWork(): void {
    completedOnce.auth = false;
    completedOnce.realtime = false;
    completedOnce.rpc_ready = false;
    completedSlices = 0;
    displayedPercent = SPLASH_START_PERCENT;
    tweenFrom = SPLASH_START_PERCENT;
    tweenTo = SPLASH_START_PERCENT;
}

/** Updates splash status copy only. Progress bar is driven by `completeSplashWork`. */
export function setSplashProgress(stage: SplashStage): void {
    const splash = document.getElementById('xd-splash');
    if (!splash) {
        return;
    }

    const label = SPLASH_STAGE_LABELS[stage];
    const status = document.getElementById('xd-splash-status')
        ?? document.getElementById('xd-splash-face-label');
    if (status) {
        status.textContent = label;
    }

    splash.setAttribute('aria-label', label);
}

/** Marks a real bootstrap step done and advances the splash bar by its weight. */
export function completeSplashWork(step: SplashWorkStep): void {
    if (step === 'bootstrap_slice') {
        if (completedSlices >= BOOTSTRAP_SLICE_COUNT) {
            return;
        }
        completedSlices += 1;
    } else if (completedOnce[step]) {
        return;
    } else {
        completedOnce[step] = true;
    }

    syncSplashBarFromWork();
}

export function hideXdSplash(): void {
    cancelSplashTween();
    resetSplashWork();

    const splash = document.getElementById('xd-splash');
    if (!splash) {
        return;
    }

    displayedPercent = SPLASH_END_PERCENT;
    applyBarWidth(SPLASH_END_PERCENT);
    splash.classList.add('xd-splash--hide');
    window.setTimeout(() => splash.remove(), SPLASH_HIDE_MS);
}
