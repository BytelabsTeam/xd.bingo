import { useCallback, useEffect, useRef, useState, type RefObject } from 'react';

const HIDE_DELAY_MS = 2000;

export function useChatScrollbarVisibility(
    listRef: RefObject<HTMLDivElement | null>,
    enabled: boolean,
) {
    const [visible, setVisible] = useState(false);
    const hideTimerRef = useRef<ReturnType<typeof setTimeout> | null>(null);
    const suppressRef = useRef(false);

    const clearHideTimer = useCallback(() => {
        if (hideTimerRef.current) {
            clearTimeout(hideTimerRef.current);
            hideTimerRef.current = null;
        }
    }, []);

    const showScrollbar = useCallback(() => {
        clearHideTimer();
        setVisible(true);
        hideTimerRef.current = setTimeout(() => {
            setVisible(false);
            hideTimerRef.current = null;
        }, HIDE_DELAY_MS);
    }, [clearHideTimer]);

    const runProgrammaticScroll = useCallback((fn: () => void) => {
        suppressRef.current = true;
        fn();
        requestAnimationFrame(() => {
            requestAnimationFrame(() => {
                suppressRef.current = false;
            });
        });
    }, []);

    useEffect(() => {
        if (!enabled) {
            setVisible(false);
            return;
        }

        const list = listRef.current;
        if (!list) return;

        const onScroll = (event: Event) => {
            if (suppressRef.current) return;
            if (event.isTrusted) {
                showScrollbar();
            }
        };

        list.addEventListener('scroll', onScroll, { passive: true });
        return () => {
            list.removeEventListener('scroll', onScroll);
            clearHideTimer();
        };
    }, [enabled, listRef, showScrollbar, clearHideTimer]);

    useEffect(() => () => clearHideTimer(), [clearHideTimer]);

    return { scrollbarVisible: visible, runProgrammaticScroll };
}
