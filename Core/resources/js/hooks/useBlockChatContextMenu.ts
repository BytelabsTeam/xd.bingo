import { useEffect, type RefObject } from 'react';

const MESSAGE_ROOT_SELECTOR = '[data-chat-message-root]';

function blockMessageContextMenu(e: Event): void {
    const target = e.target;
    if (!(target instanceof Element) || !target.closest(MESSAGE_ROOT_SELECTOR)) {
        return;
    }
    e.preventDefault();
}

/** Capture-phase block on a scroll container (message list). */
export function useBlockChatContextMenu(
    containerRef: RefObject<HTMLElement | null>,
    active = true,
    /** Re-attach when the list mounts (e.g. after messages load). */
    deps: readonly unknown[] = [],
) {
    useEffect(() => {
        const container = containerRef.current;
        if (!container || !active) {
            return;
        }

        container.addEventListener('contextmenu', blockMessageContextMenu, true);

        return () => {
            container.removeEventListener('contextmenu', blockMessageContextMenu, true);
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps -- deps supplied by caller
    }, [active, containerRef, ...deps]);
}

/** Fallback for DevTools mobile emulation / browsers that fire contextmenu on window. */
export function useBlockChatContextMenuOnWindow(active = true) {
    useEffect(() => {
        if (!active) {
            return;
        }

        window.addEventListener('contextmenu', blockMessageContextMenu, true);

        return () => {
            window.removeEventListener('contextmenu', blockMessageContextMenu, true);
        };
    }, [active]);
}
