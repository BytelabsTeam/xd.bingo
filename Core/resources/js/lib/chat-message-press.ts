/** Matches long-press delay in `useMessageLongPress`. */
export const CHAT_MESSAGE_HOLD_MS = 480;

const HOLD_ACTIVE_CLASS = 'chat-message-hold-active';
const HOLDING_CLASS = 'chat-message-holding';
const HOLD_ROOT_CLASS = 'chat-message-hold-root';

function forceReflow(el: HTMLElement): void {
    void el.getBoundingClientRect();
}

/**
 * Start press scale via CSS transition (sync DOM, no React render).
 * Double rAF ensures the browser commits scale(1) before animating down.
 */
export function startMessagePressVisual(
    bubble: HTMLElement | null,
    root: HTMLElement | null,
): void {
    if (!bubble) {
        return;
    }

    bubble.classList.remove(HOLD_ACTIVE_CLASS);
    bubble.classList.add(HOLDING_CLASS);
    bubble.style.setProperty('--chat-hold-duration', `${CHAT_MESSAGE_HOLD_MS}ms`);
    forceReflow(bubble);

    root?.classList.add(HOLD_ROOT_CLASS);

    requestAnimationFrame(() => {
        requestAnimationFrame(() => {
            bubble.classList.add(HOLD_ACTIVE_CLASS);
        });
    });
}

export function stopMessagePressVisual(
    bubble: HTMLElement | null,
    root: HTMLElement | null,
): void {
    bubble?.classList.remove(HOLD_ACTIVE_CLASS, HOLDING_CLASS);
    bubble?.style.removeProperty('--chat-hold-duration');
    root?.classList.remove(HOLD_ROOT_CLASS);
}
