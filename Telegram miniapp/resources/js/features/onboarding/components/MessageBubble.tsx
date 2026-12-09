import { useEffect, useMemo, useRef, useState } from 'react';
import type { AiOnboardingMessage } from '@/platform/api/types';

const TYPING_SPEED_MS = 18;

function formatBubbleTime(date: Date): string {
    return date.toLocaleTimeString('en-US', {
        hour: 'numeric',
        minute: '2-digit',
        hour12: true,
    });
}

function IconChecks(props: React.SVGProps<SVGSVGElement>) {
    return (
        <svg viewBox="0 0 20 14" fill="none" aria-hidden="true" {...props}>
            <path d="M1 7.5l4 4.5L7.5 9.5" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" />
            <path d="M6.5 7.5l4 4.5L19 2.5" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" />
        </svg>
    );
}

interface MessageBubbleProps {
    message: AiOnboardingMessage;
    /** When true, assistant messages reveal with a typewriter effect. */
    animate?: boolean;
}

export function MessageBubble({ message, animate = false }: MessageBubbleProps) {
    const isUser = message.role === 'user';
    const isPhoto = isUser && message.content_type === 'image' && !!message.photo_url;
    const shouldAnimate = !isUser && animate && !isPhoto;

    const timeLabel = useMemo(() => formatBubbleTime(new Date()), []);

    const [displayed, setDisplayed] = useState(shouldAnimate ? '' : message.content);
    const indexRef = useRef(shouldAnimate ? 0 : message.content.length);
    const rafRef = useRef<number | null>(null);
    const lastTickRef = useRef<number>(0);

    useEffect(() => {
        if (!shouldAnimate) {
            setDisplayed(message.content);
            return;
        }

        indexRef.current = 0;
        setDisplayed('');

        function tick(now: number) {
            const elapsed = now - lastTickRef.current;

            if (elapsed >= TYPING_SPEED_MS) {
                lastTickRef.current = now;
                indexRef.current += 1;
                setDisplayed(message.content.slice(0, indexRef.current));
            }

            if (indexRef.current < message.content.length) {
                rafRef.current = requestAnimationFrame(tick);
            }
        }

        rafRef.current = requestAnimationFrame(tick);

        return () => {
            if (rafRef.current !== null) {
                cancelAnimationFrame(rafRef.current);
            }
        };
    // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [message.content, shouldAnimate]);

    if (isPhoto) {
        return (
            <div className="ai-ob-row ai-ob-row--user">
                <div className="ai-ob-bubble ai-ob-bubble--user ai-ob-bubble--photo ai-ob-bubble--brutal">
                    <img src={message.photo_url} alt="" className="ai-ob-photo-thumb" />
                </div>
            </div>
        );
    }

    return (
        <div className={`ai-ob-row ai-ob-row--${isUser ? 'user' : 'assistant'}`}>
            <div className={`ai-ob-bubble ai-ob-bubble--${isUser ? 'user' : 'assistant'} ai-ob-bubble--brutal`}>
                <div className="ai-ob-bubble__text">
                    {displayed}
                    {shouldAnimate && displayed.length < message.content.length && (
                        <span className="ai-ob-cursor" aria-hidden="true" />
                    )}
                </div>
                <footer className={`ai-ob-bubble__meta${isUser ? ' ai-ob-bubble__meta--user' : ''}`}>
                    <span className="ai-ob-bubble__time">{timeLabel}</span>
                    {isUser ? <IconChecks className="ai-ob-bubble__checks" width={18} height={12} /> : null}
                </footer>
            </div>
        </div>
    );
}
