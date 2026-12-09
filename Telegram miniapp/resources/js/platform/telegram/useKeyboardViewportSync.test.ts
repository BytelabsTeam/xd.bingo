import { describe, expect, it } from 'vitest';
import { computeKeyboardInset, resolveAppViewportHeight } from './useKeyboardViewportSync';

describe('computeKeyboardInset', () => {
    it('returns 0 when visualViewport is missing', () => {
        expect(computeKeyboardInset(800, null)).toBe(0);
        expect(computeKeyboardInset(800, undefined)).toBe(0);
    });

    it('returns 0 when the keyboard is closed', () => {
        expect(computeKeyboardInset(800, { height: 800, offsetTop: 0 })).toBe(0);
    });

    it('measures keyboard overlap from visualViewport height', () => {
        expect(computeKeyboardInset(800, { height: 450, offsetTop: 0 })).toBe(350);
    });

    it('accounts for visualViewport offsetTop when the page shifts', () => {
        expect(computeKeyboardInset(800, { height: 450, offsetTop: 50 })).toBe(300);
    });

    it('never returns a negative inset', () => {
        expect(computeKeyboardInset(800, { height: 900, offsetTop: 0 })).toBe(0);
    });
});

describe('resolveAppViewportHeight', () => {
    it('uses visualViewport height when the keyboard is open', () => {
        expect(resolveAppViewportHeight({
            innerHeight: 800,
            viewport: { height: 450, offsetTop: 0 },
            tgViewportHeightPx: null,
        })).toEqual({ keyboardInset: 350, appHeight: 450 });
    });

    it('prefers the smaller telegram viewport height when both shrink', () => {
        expect(resolveAppViewportHeight({
            innerHeight: 800,
            viewport: { height: 450, offsetTop: 0 },
            tgViewportHeightPx: 420,
        })).toEqual({ keyboardInset: 350, appHeight: 420 });
    });

    it('prefers telegram stable viewport height when the keyboard is closed', () => {
        expect(resolveAppViewportHeight({
            innerHeight: 800,
            viewport: { height: 800, offsetTop: 0 },
            tgViewportHeightPx: 720,
            tgStableViewportHeightPx: 780,
        })).toEqual({ keyboardInset: 0, appHeight: 720 });
    });

    it('never exceeds the visible viewport when stable height is larger', () => {
        expect(resolveAppViewportHeight({
            innerHeight: 600,
            viewport: { height: 600, offsetTop: 0 },
            tgViewportHeightPx: 650,
            tgStableViewportHeightPx: 800,
        })).toEqual({ keyboardInset: 0, appHeight: 600 });
    });

    it('falls back to telegram viewport height when stable height is missing', () => {
        expect(resolveAppViewportHeight({
            innerHeight: 800,
            viewport: { height: 800, offsetTop: 0 },
            tgViewportHeightPx: 780,
            tgStableViewportHeightPx: null,
        })).toEqual({ keyboardInset: 0, appHeight: 780 });
    });

    it('uses telegram viewport height when the keyboard is closed', () => {
        expect(resolveAppViewportHeight({
            innerHeight: 800,
            viewport: { height: 800, offsetTop: 0 },
            tgViewportHeightPx: 780,
        })).toEqual({ keyboardInset: 0, appHeight: 780 });
    });

    it('falls back to innerHeight when no telegram height is available', () => {
        expect(resolveAppViewportHeight({
            innerHeight: 800,
            viewport: { height: 800, offsetTop: 0 },
            tgViewportHeightPx: null,
        })).toEqual({ keyboardInset: 0, appHeight: 800 });
    });
});
