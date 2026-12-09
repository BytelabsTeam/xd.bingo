import { useEffect } from 'react';

const FOCUSABLE_INPUT_SELECTOR =
    'input:not([type="hidden"]):not([type="file"]), textarea';

export function isFocusableInput(element: Element | null): element is HTMLElement {
    if (!element || typeof (element as HTMLElement).matches !== 'function') {
        return false;
    }
    return (element as HTMLElement).matches(FOCUSABLE_INPUT_SELECTOR);
}

export function keepFocusedInputVisible(): void {
    const active = document.activeElement;
    if (!isFocusableInput(active)) {
        return;
    }
    active.scrollIntoView({ block: 'nearest', inline: 'nearest' });
}

export function scheduleFocusedInputVisibility(): void {
    keepFocusedInputVisible();
    window.setTimeout(keepFocusedInputVisible, 150);
    window.setTimeout(keepFocusedInputVisible, 400);
}

/** Keep text inputs above the soft keyboard across the mini app. */
export function useFocusedInputVisibility(): void {
    useEffect(() => {
        const handleFocusIn = (event: FocusEvent) => {
            if (!isFocusableInput(event.target as Element)) {
                return;
            }
            scheduleFocusedInputVisibility();
        };

        const handleViewportChange = () => {
            keepFocusedInputVisible();
        };

        document.addEventListener('focusin', handleFocusIn);

        const vv = window.visualViewport;
        vv?.addEventListener('resize', handleViewportChange);
        vv?.addEventListener('scroll', handleViewportChange);

        return () => {
            document.removeEventListener('focusin', handleFocusIn);
            vv?.removeEventListener('resize', handleViewportChange);
            vv?.removeEventListener('scroll', handleViewportChange);
        };
    }, []);
}
