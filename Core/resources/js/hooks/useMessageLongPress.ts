import {
    useCallback,
    useEffect,
    useRef,
    useState,
    type MouseEvent as ReactMouseEvent,
    type PointerEvent as ReactPointerEvent,
    type RefObject,
} from 'react';
import {
    CHAT_MESSAGE_HOLD_MS,
    startMessagePressVisual,
    stopMessagePressVisual,
} from '@/lib/chat-message-press';

const MOVE_CANCEL_PX = 12;
const OPEN_COOLDOWN_MS = 400;

type UseMessageLongPressOptions = {
    enabled: boolean;
    rootEl: HTMLElement | null;
    bubbleElRef: RefObject<HTMLElement | null>;
    pressFeedback?: boolean;
    onLongPress: () => void;
};

function useCoarsePointer(): boolean {
    const [coarse, setCoarse] = useState(
        () => typeof window !== 'undefined' && window.matchMedia('(pointer: coarse)').matches,
    );

    useEffect(() => {
        const mq = window.matchMedia('(pointer: coarse)');
        const update = () => setCoarse(mq.matches);
        update();
        mq.addEventListener('change', update);
        return () => mq.removeEventListener('change', update);
    }, []);

    return coarse;
}

function useNarrowChatViewport(): boolean {
    const [narrow, setNarrow] = useState(
        () =>
            typeof window !== 'undefined' &&
            window.matchMedia('(max-width: 768px)').matches,
    );

    useEffect(() => {
        const mq = window.matchMedia('(max-width: 768px)');
        const update = () => setNarrow(mq.matches);
        update();
        mq.addEventListener('change', update);
        return () => mq.removeEventListener('change', update);
    }, []);

    return narrow;
}

export function useMessageLongPress({
    enabled,
    rootEl,
    bubbleElRef,
    pressFeedback = true,
    onLongPress,
}: UseMessageLongPressOptions) {
    const timerRef = useRef<ReturnType<typeof setTimeout> | null>(null);
    const originRef = useRef<{ x: number; y: number } | null>(null);
    const firedRef = useRef(false);
    const lastOpenRef = useRef(0);
    const onLongPressRef = useRef(onLongPress);
    const isCoarse = useCoarsePointer();
    const isNarrowViewport = useNarrowChatViewport();

    onLongPressRef.current = onLongPress;

    const clearTimer = useCallback(() => {
        if (timerRef.current) {
            clearTimeout(timerRef.current);
            timerRef.current = null;
        }
    }, []);

    const resetHoldVisual = useCallback(() => {
        stopMessagePressVisual(bubbleElRef.current, rootEl);
    }, [bubbleElRef, rootEl]);

    const triggerOpen = useCallback(() => {
        const now = Date.now();
        if (now - lastOpenRef.current < OPEN_COOLDOWN_MS) {
            return;
        }
        lastOpenRef.current = now;
        firedRef.current = true;
        resetHoldVisual();
        if (typeof navigator !== 'undefined' && navigator.vibrate) {
            navigator.vibrate(12);
        }
        onLongPressRef.current();
    }, [resetHoldVisual]);

    useEffect(() => {
        if (!rootEl || !enabled) {
            return;
        }

        return () => {
            stopMessagePressVisual(bubbleElRef.current, rootEl);
        };
    }, [bubbleElRef, enabled, rootEl]);

    const onPointerDown = useCallback(
        (e: ReactPointerEvent<HTMLElement>) => {
            if (!enabled || e.button !== 0) {
                return;
            }
            firedRef.current = false;
            const showPress =
                pressFeedback &&
                (isCoarse || e.pointerType === 'touch' || (e.pointerType === 'mouse' && isNarrowViewport));
            originRef.current = { x: e.clientX, y: e.clientY };
            clearTimer();
            resetHoldVisual();

            if (showPress) {
                startMessagePressVisual(bubbleElRef.current, rootEl);
            }

            timerRef.current = setTimeout(() => {
                triggerOpen();
            }, CHAT_MESSAGE_HOLD_MS);
        },
        [
            bubbleElRef,
            clearTimer,
            enabled,
            isCoarse,
            isNarrowViewport,
            pressFeedback,
            resetHoldVisual,
            rootEl,
            triggerOpen,
        ],
    );

    const onPointerMove = useCallback(
        (e: ReactPointerEvent<HTMLElement>) => {
            const origin = originRef.current;
            if (!origin || firedRef.current) {
                return;
            }
            const dx = e.clientX - origin.x;
            const dy = e.clientY - origin.y;
            if (Math.hypot(dx, dy) > MOVE_CANCEL_PX) {
                clearTimer();
                resetHoldVisual();
            }
        },
        [clearTimer, resetHoldVisual],
    );

    const endPointer = useCallback(() => {
        clearTimer();
        resetHoldVisual();
        originRef.current = null;
    }, [clearTimer, resetHoldVisual]);

    const onContextMenu = useCallback(
        (e: ReactMouseEvent<HTMLElement>) => {
            if (!enabled) {
                return;
            }
            e.preventDefault();
            e.stopPropagation();
            clearTimer();
            resetHoldVisual();
            triggerOpen();
        },
        [clearTimer, enabled, resetHoldVisual, triggerOpen],
    );

    const onSelectStart = useCallback(
        (e: React.SyntheticEvent<HTMLElement>) => {
            if (!enabled) {
                return;
            }
            e.preventDefault();
        },
        [enabled],
    );

    const onDragStart = useCallback(
        (e: React.DragEvent<HTMLElement>) => {
            if (!enabled) {
                return;
            }
            e.preventDefault();
        },
        [enabled],
    );

    return {
        longPressActive: firedRef,
        pointerHandlers: {
            onPointerDown,
            onPointerMove,
            onPointerUp: endPointer,
            onPointerCancel: endPointer,
        },
        menuHandlers: {
            onContextMenu,
            onSelectStart,
            onDragStart,
        },
    };
}
