import { useEffect } from 'react';
import { resolveTelegramWebApp } from './mockTelegramWebApp';

export interface VisualViewportLike {
    height: number;
    offsetTop: number;
}

/** Overlap between the layout viewport and the on-screen keyboard. */
export function computeKeyboardInset(
    innerHeight: number,
    viewport: VisualViewportLike | null | undefined,
): number {
    if (!viewport) {
        return 0;
    }
    return Math.max(0, innerHeight - viewport.height - viewport.offsetTop);
}

function parsePx(value: string): number | null {
    const trimmed = value.trim();
    if (!trimmed) {
        return null;
    }
    if (trimmed.endsWith('px')) {
        const parsed = Number.parseFloat(trimmed);
        return Number.isFinite(parsed) ? parsed : null;
    }
    return null;
}

function readTgViewportHeights(root: HTMLElement): {
    tgViewportHeightPx: number | null;
    tgStableViewportHeightPx: number | null;
} {
    const styles = getComputedStyle(root);
    return {
        tgStableViewportHeightPx: parsePx(styles.getPropertyValue('--tg-viewport-stable-height')),
        tgViewportHeightPx: parsePx(styles.getPropertyValue('--tg-viewport-height')),
    };
}

export function resolveAppViewportHeight(args: {
    innerHeight: number;
    viewport: VisualViewportLike | null | undefined;
    tgViewportHeightPx: number | null;
    tgStableViewportHeightPx?: number | null;
}): { keyboardInset: number; appHeight: number } {
    const keyboardInset = computeKeyboardInset(args.innerHeight, args.viewport);
    const visualHeight = args.viewport
        ? args.viewport.offsetTop + args.viewport.height
        : args.innerHeight;

    const candidates = [visualHeight];
    if (args.tgViewportHeightPx !== null && args.tgViewportHeightPx > 0) {
        candidates.push(args.tgViewportHeightPx);
    }

    let appHeight: number;
    if (keyboardInset > 0) {
        appHeight = Math.min(...candidates);
    } else {
        const closedCandidates = [visualHeight, args.innerHeight];
        if (args.tgViewportHeightPx !== null && args.tgViewportHeightPx > 0) {
            closedCandidates.push(args.tgViewportHeightPx);
        }
        if (args.tgStableViewportHeightPx !== null && args.tgStableViewportHeightPx > 0) {
            closedCandidates.push(args.tgStableViewportHeightPx);
        }
        appHeight = Math.min(...closedCandidates);
    }

    return { keyboardInset, appHeight };
}

/** Sync CSS vars so chat shells shrink when the soft keyboard is visible. */
export function syncKeyboardViewport(root: HTMLElement = document.documentElement): void {
    const { tgViewportHeightPx, tgStableViewportHeightPx } = readTgViewportHeights(root);
    const { keyboardInset, appHeight } = resolveAppViewportHeight({
        innerHeight: window.innerHeight,
        viewport: window.visualViewport,
        tgViewportHeightPx,
        tgStableViewportHeightPx,
    });

    root.style.setProperty('--keyboard-inset', `${keyboardInset}px`);
    root.style.setProperty('--app-viewport-height', `${appHeight}px`);
}

export function useKeyboardViewportSync(): void {
    useEffect(() => {
        const root = document.documentElement;
        const sync = () => syncKeyboardViewport(root);

        sync();

        const vv = window.visualViewport;
        vv?.addEventListener('resize', sync);
        vv?.addEventListener('scroll', sync);
        window.addEventListener('resize', sync);

        const wa = resolveTelegramWebApp();
        wa.onEvent?.('viewportChanged', sync);

        return () => {
            vv?.removeEventListener('resize', sync);
            vv?.removeEventListener('scroll', sync);
            window.removeEventListener('resize', sync);
            wa.offEvent?.('viewportChanged', sync);
            root.style.removeProperty('--keyboard-inset');
            root.style.removeProperty('--app-viewport-height');
        };
    }, []);
}
