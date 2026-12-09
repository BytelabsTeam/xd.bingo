export type OverflowMenuAnchor = { top: number; left: number };

const DEFAULT_PANEL_WIDTH = 220;
const DEFAULT_PANEL_HEIGHT = 180;
const GAP = 4;
const MARGIN = 8;

/** Position a compact overflow panel just below a trigger, clamped to the viewport. */
export function positionOverflowMenu(
    trigger: DOMRect,
    opts?: { panelWidth?: number; panelHeight?: number },
): OverflowMenuAnchor {
    const panelWidth = opts?.panelWidth ?? DEFAULT_PANEL_WIDTH;
    const panelHeight = opts?.panelHeight ?? DEFAULT_PANEL_HEIGHT;
    const vw = window.innerWidth;
    const vh = window.innerHeight;

    let top = trigger.bottom + GAP;
    if (top + panelHeight > vh - MARGIN) {
        top = Math.max(MARGIN, trigger.top - GAP - panelHeight);
    }

    // Hang toward the screen edge nearest the trigger (Telegram-like).
    const preferLeft = trigger.left + trigger.width / 2 < vw / 2;
    let left = preferLeft ? trigger.left : trigger.right - panelWidth;
    left = Math.min(Math.max(MARGIN, left), vw - MARGIN - panelWidth);

    return { top, left };
}
