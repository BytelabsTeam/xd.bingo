import { describe, expect, it, vi, beforeEach, afterEach } from 'vitest';
import {
    formatMediaDuration,
    formatRemainingMediaDuration,
    isValidMediaDuration,
    probeBlobMediaDuration,
} from './media-duration';

describe('media-duration', () => {
    it('rejects Infinity, NaN, and non-positive values', () => {
        expect(isValidMediaDuration(Infinity)).toBe(false);
        expect(isValidMediaDuration(NaN)).toBe(false);
        expect(isValidMediaDuration(0)).toBe(false);
        expect(isValidMediaDuration(-1)).toBe(false);
        expect(isValidMediaDuration(12.5)).toBe(true);
    });

    it('formats valid seconds and falls back to 0:00 for invalid input', () => {
        expect(formatMediaDuration(65)).toBe('1:05');
        expect(formatMediaDuration(0)).toBe('0:00');
        expect(formatMediaDuration(Infinity)).toBe('0:00');
        expect(formatMediaDuration(NaN)).toBe('0:00');
    });

    it('formats remaining time; unplayed equals total duration', () => {
        expect(formatRemainingMediaDuration(12, 0)).toBe('0:12');
        expect(formatRemainingMediaDuration(65, 5)).toBe('1:00');
        expect(formatRemainingMediaDuration(10, 10)).toBe('0:00');
        expect(formatRemainingMediaDuration(10, 12)).toBe('0:00');
    });

    it('does not produce Infinity:NaN for remaining-time style calculations', () => {
        const duration = Infinity;
        const progress = 3;
        expect(formatRemainingMediaDuration(duration, progress)).toBe('0:00');
        expect(formatMediaDuration(Math.max(0, duration - progress))).toBe('0:00');
    });

    describe('probeBlobMediaDuration', () => {
        const originalFetch = globalThis.fetch;

        beforeEach(() => {
            vi.restoreAllMocks();
            /** Probing reads window.AudioContext directly, absent in Vitest's node environment. */
            vi.stubGlobal('window', {});
        });

        afterEach(() => {
            globalThis.fetch = originalFetch;
            vi.unstubAllGlobals();
        });

        it('returns null for non-blob URLs', async () => {
            expect(await probeBlobMediaDuration('https://example.com/a.webm')).toBeNull();
        });

        it('returns decoded duration for blob URLs', async () => {
            globalThis.fetch = vi.fn().mockResolvedValue({
                arrayBuffer: async () => new ArrayBuffer(8),
            }) as unknown as typeof fetch;

            const close = vi.fn().mockResolvedValue(undefined);
            const decodeAudioData = vi.fn().mockResolvedValue({ duration: 7.4 });
            window.AudioContext = vi.fn().mockImplementation(() => ({
                decodeAudioData,
                close,
            })) as unknown as typeof AudioContext;

            await expect(probeBlobMediaDuration('blob:https://app/voice')).resolves.toBe(7.4);
            expect(close).toHaveBeenCalled();
        });

        it('returns null when decode fails', async () => {
            globalThis.fetch = vi.fn().mockResolvedValue({
                arrayBuffer: async () => new ArrayBuffer(8),
            }) as unknown as typeof fetch;

            window.AudioContext = vi.fn().mockImplementation(() => ({
                decodeAudioData: vi.fn().mockRejectedValue(new Error('bad')),
                close: vi.fn().mockResolvedValue(undefined),
            })) as unknown as typeof AudioContext;

            await expect(probeBlobMediaDuration('blob:https://app/voice')).resolves.toBeNull();
        });
    });
});
