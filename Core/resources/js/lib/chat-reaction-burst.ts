/** Matches `chat-action-menu-out` duration in app.css */
export const CHAT_ACTION_MENU_CLOSE_MS = 220;

export function messageHasOwnReaction(
    reactions: { emoji: string; reacted?: boolean; includes_me?: boolean }[] | undefined,
    emoji: string,
): boolean {
    return (
        reactions?.some((r) => (r.reacted ?? r.includes_me) && r.emoji === emoji) ?? false
    );
}

export function reactionBurstAnchorForMessage(messageId: number): { x: number; y: number } | null {
    const root = document.querySelector<HTMLElement>(`[data-message-id="${messageId}"]`);
    if (!root) {
        return null;
    }

    const target =
        root.querySelector<HTMLElement>('[data-reaction-pill]') ??
        root.querySelector<HTMLElement>('[data-message-reactions]') ??
        root.querySelector<HTMLElement>('[data-message-bubble]');

    if (!target) {
        return null;
    }

    const rect = target.getBoundingClientRect();
    return {
        x: rect.left + rect.width / 2,
        y: rect.top + rect.height / 2,
    };
}

export function waitMs(ms: number): Promise<void> {
    return new Promise((resolve) => window.setTimeout(resolve, ms));
}

/** Wait until the reaction pill (or fallback) is in the DOM after patchMessage. */
export async function waitForReactionBurstAnchor(
    messageId: number,
    maxFrames = 14,
): Promise<{ x: number; y: number } | null> {
    for (let i = 0; i < maxFrames; i++) {
        await new Promise<void>((resolve) => requestAnimationFrame(() => resolve()));
        const anchor = reactionBurstAnchorForMessage(messageId);
        if (anchor) {
            return anchor;
        }
        await waitMs(32);
    }

    return reactionBurstAnchorForMessage(messageId);
}
