import { useCallback, useEffect } from 'react';

export function useScrollToBottomOnKeyboard(
    scrollToBottom: (behavior: ScrollBehavior) => void,
) {
    useEffect(() => {
        const vv = window.visualViewport;
        if (!vv) {
            return undefined;
        }
        const handle = () => scrollToBottom('auto');
        vv.addEventListener('resize', handle);
        vv.addEventListener('scroll', handle);
        return () => {
            vv.removeEventListener('resize', handle);
            vv.removeEventListener('scroll', handle);
        };
    }, [scrollToBottom]);

    const onComposerFocus = useCallback(() => {
        scrollToBottom('auto');
        window.setTimeout(() => scrollToBottom('auto'), 150);
        window.setTimeout(() => scrollToBottom('smooth'), 400);
    }, [scrollToBottom]);

    return { onComposerFocus };
}
