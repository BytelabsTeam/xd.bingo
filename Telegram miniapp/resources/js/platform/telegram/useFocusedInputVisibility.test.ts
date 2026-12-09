import { afterEach, describe, expect, it, vi } from 'vitest';
import {
    isFocusableInput,
    keepFocusedInputVisible,
    scheduleFocusedInputVisibility,
} from './useFocusedInputVisibility';

function mockInput(type = 'text') {
    return {
        matches: (selector: string) => selector.includes('input') && type !== 'hidden' && type !== 'file',
        scrollIntoView: vi.fn(),
    } as unknown as HTMLElement;
}

function mockTextarea() {
    return {
        matches: (selector: string) => selector.includes('textarea'),
        scrollIntoView: vi.fn(),
    } as unknown as HTMLElement;
}

describe('isFocusableInput', () => {
    it('accepts text inputs and textareas', () => {
        expect(isFocusableInput(mockInput() as unknown as Element)).toBe(true);
        expect(isFocusableInput(mockTextarea() as unknown as Element)).toBe(true);
    });

    it('rejects hidden and file inputs', () => {
        const hidden = {
            matches: () => false,
        } as unknown as HTMLElement;
        expect(isFocusableInput(hidden as unknown as Element)).toBe(false);
        expect(isFocusableInput(null)).toBe(false);
    });
});

describe('keepFocusedInputVisible', () => {
    afterEach(() => {
        vi.unstubAllGlobals();
        vi.useRealTimers();
    });

    it('scrolls the focused textarea into view', () => {
        const textarea = mockTextarea();
        vi.stubGlobal('document', { activeElement: textarea });

        keepFocusedInputVisible();

        expect(textarea.scrollIntoView).toHaveBeenCalledWith({ block: 'nearest', inline: 'nearest' });
    });

    it('ignores non-input active elements', () => {
        const button = {
            matches: () => false,
            scrollIntoView: vi.fn(),
        };
        vi.stubGlobal('document', { activeElement: button });

        keepFocusedInputVisible();

        expect(button.scrollIntoView).not.toHaveBeenCalled();
    });

    it('schedules repeated visibility checks', () => {
        vi.useFakeTimers();
        const input = mockInput();
        vi.stubGlobal('document', { activeElement: input });
        vi.stubGlobal('window', globalThis);

        scheduleFocusedInputVisibility();
        expect(input.scrollIntoView).toHaveBeenCalledTimes(1);

        vi.advanceTimersByTime(150);
        expect(input.scrollIntoView).toHaveBeenCalledTimes(2);

        vi.advanceTimersByTime(250);
        expect(input.scrollIntoView).toHaveBeenCalledTimes(3);
    });
});
