import { useEffect, useRef, useState } from 'react';

const TYPING_SPEED_MS = 18;

/**
 * ChatGPT-style character reveal for a completed string.
 */
export function useTypewriterText(text: string | null, enabled: boolean): {
    displayed: string;
    isTyping: boolean;
} {
    const [displayed, setDisplayed] = useState('');
    const indexRef = useRef(0);
    const rafRef = useRef<number | null>(null);
    const lastTickRef = useRef(0);

    useEffect(() => {
        if (rafRef.current !== null) {
            cancelAnimationFrame(rafRef.current);
            rafRef.current = null;
        }

        if (!enabled || !text) {
            setDisplayed('');
            indexRef.current = 0;
            return;
        }

        indexRef.current = 0;
        setDisplayed('');
        lastTickRef.current = 0;

        const tick = (now: number) => {
            if (now - lastTickRef.current >= TYPING_SPEED_MS) {
                lastTickRef.current = now;
                indexRef.current += 1;
                setDisplayed(text.slice(0, indexRef.current));
            }

            if (indexRef.current < text.length) {
                rafRef.current = requestAnimationFrame(tick);
            } else {
                rafRef.current = null;
            }
        };

        rafRef.current = requestAnimationFrame(tick);

        return () => {
            if (rafRef.current !== null) {
                cancelAnimationFrame(rafRef.current);
                rafRef.current = null;
            }
        };
    }, [text, enabled]);

    const isTyping = Boolean(enabled && text && displayed.length < text.length);

    return { displayed, isTyping };
}
