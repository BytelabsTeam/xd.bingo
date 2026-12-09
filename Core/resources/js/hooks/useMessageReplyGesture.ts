import { useCallback, useEffect, useRef, useState, type PointerEvent } from 'react';

const SWIPE_COMMIT_PX = 72;
const SWIPE_MAX_PX = 96;
const AXIS_LOCK_PX = 10;

function useMediaQuery(query: string): boolean {
    const [matches, setMatches] = useState(
        () => typeof window !== 'undefined' && window.matchMedia(query).matches,
    );

    useEffect(() => {
        const mq = window.matchMedia(query);
        const update = () => setMatches(mq.matches);
        update();
        mq.addEventListener('change', update);
        return () => mq.removeEventListener('change', update);
    }, [query]);

    return matches;
}

type UseMessageReplyGestureOptions = {
    enabled: boolean;
    /** Kept for callers; swipe direction is the same for own and partner bubbles. */
    isOwn: boolean;
    onReply?: () => void;
};

export function useMessageReplyGesture({
    enabled,
    isOwn,
    onReply,
}: UseMessageReplyGestureOptions) {
    const prefersCoarsePointer = useMediaQuery('(pointer: coarse)');
    const prefersFinePointer = useMediaQuery('(hover: hover) and (pointer: fine)');

    const [offset, setOffset] = useState(0);
    const offsetRef = useRef(0);
    const [swiping, setSwiping] = useState(false);
    const dragRef = useRef<{
        pointerId: number;
        startX: number;
        startY: number;
        axis: 'x' | 'y' | null;
    } | null>(null);

    const clampOffset = useCallback((dx: number) => Math.max(-SWIPE_MAX_PX, Math.min(0, dx)), []);

    const setDragOffset = useCallback((value: number) => {
        offsetRef.current = value;
        setOffset(value);
    }, []);

    const resetDrag = useCallback(() => {
        dragRef.current = null;
        setDragOffset(0);
        setSwiping(false);
    }, [setDragOffset]);

    const onPointerDown = useCallback(
        (e: PointerEvent<HTMLDivElement>) => {
            if (!enabled || !onReply || !prefersCoarsePointer || e.button !== 0) {
                return;
            }
            dragRef.current = {
                pointerId: e.pointerId,
                startX: e.clientX,
                startY: e.clientY,
                axis: null,
            };
            e.currentTarget.setPointerCapture(e.pointerId);
        },
        [enabled, onReply, prefersCoarsePointer],
    );

    const onPointerMove = useCallback(
        (e: PointerEvent<HTMLDivElement>) => {
            const drag = dragRef.current;
            if (!drag || drag.pointerId !== e.pointerId) {
                return;
            }

            const dx = e.clientX - drag.startX;
            const dy = e.clientY - drag.startY;

            if (drag.axis === null) {
                if (Math.abs(dx) < AXIS_LOCK_PX && Math.abs(dy) < AXIS_LOCK_PX) {
                    return;
                }
                drag.axis = Math.abs(dx) > Math.abs(dy) ? 'x' : 'y';
                if (drag.axis === 'y') {
                    try {
                        e.currentTarget.releasePointerCapture(e.pointerId);
                    } catch {
                        /* already released */
                    }
                    resetDrag();
                    return;
                }
                setSwiping(true);
            }

            if (drag.axis !== 'x') {
                return;
            }

            const allowed = dx < 0;
            setDragOffset(allowed ? clampOffset(dx) : 0);
        },
        [clampOffset, resetDrag],
    );

    const onPointerEnd = useCallback(
        (e: PointerEvent<HTMLDivElement>) => {
            const drag = dragRef.current;
            if (!drag || drag.pointerId !== e.pointerId) {
                return;
            }

            try {
                e.currentTarget.releasePointerCapture(e.pointerId);
            } catch {
                /* already released */
            }

            const currentOffset = offsetRef.current;
            const committed = currentOffset <= -SWIPE_COMMIT_PX;
            if (committed && onReply) {
                onReply();
            }

            resetDrag();
        },
        [onReply, resetDrag],
    );

    const onDoubleClick = useCallback(() => {
        if (!enabled || !onReply || !prefersFinePointer) {
            return;
        }
        onReply();
    }, [enabled, onReply, prefersFinePointer]);

    const replySwipeProgress =
        swiping && Math.abs(offset) > 0
            ? Math.min(1, Math.abs(offset) / SWIPE_COMMIT_PX)
            : 0;

    const showReplyHint = prefersCoarsePointer && replySwipeProgress > 0.06;

    return {
        offset,
        swiping,
        replySwipeProgress,
        showReplyHint,
        swipeEnabled: prefersCoarsePointer && enabled && Boolean(onReply),
        doubleClickEnabled: prefersFinePointer && enabled && Boolean(onReply),
        rowProps: {
            onPointerDown,
            onPointerMove,
            onPointerUp: onPointerEnd,
            onPointerCancel: onPointerEnd,
            onDoubleClick,
        },
    };
}
