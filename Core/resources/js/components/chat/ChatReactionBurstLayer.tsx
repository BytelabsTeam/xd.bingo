import { useEffect, useState } from 'react';
import { createPortal } from 'react-dom';
import { cn } from '@/lib/utils';

export type ReactionBurst = {
    id: string;
    emoji: string;
    x: number;
    y: number;
};

interface ChatReactionBurstLayerProps {
    bursts: ReactionBurst[];
    onDone: (id: string) => void;
}

function BurstParticle({ burst, onDone }: { burst: ReactionBurst; onDone: () => void }) {
    useEffect(() => {
        const timer = window.setTimeout(onDone, 720);
        return () => window.clearTimeout(timer);
    }, [onDone]);

    const offsets = [
        { dx: 0, dy: 0, delay: 0, scale: 1 },
        { dx: -28, dy: -18, delay: 40, scale: 0.55 },
        { dx: 24, dy: -22, delay: 55, scale: 0.5 },
        { dx: -16, dy: 20, delay: 70, scale: 0.45 },
        { dx: 20, dy: 16, delay: 85, scale: 0.48 },
    ];

    return (
        <>
            {offsets.map((particle, index) => (
                <span
                    key={`${burst.id}-${index}`}
                    aria-hidden
                    className={cn(
                        'chat-reaction-burst-particle pointer-events-none fixed z-[80] select-none',
                        index === 0 && 'chat-reaction-burst-main',
                    )}
                    style={{
                        left: burst.x + particle.dx,
                        top: burst.y + particle.dy,
                        animationDelay: `${particle.delay}ms`,
                        fontSize: index === 0 ? '3.25rem' : '1.35rem',
                    }}
                >
                    {burst.emoji}
                </span>
            ))}
        </>
    );
}

export function ChatReactionBurstLayer({ bursts, onDone }: ChatReactionBurstLayerProps) {
    const [mounted, setMounted] = useState(false);

    useEffect(() => {
        setMounted(true);
    }, []);

    if (!mounted || bursts.length === 0) {
        return null;
    }

    return createPortal(
        <div className="pointer-events-none fixed inset-0 z-[80] overflow-hidden" aria-hidden>
            {bursts.map((burst) => (
                <BurstParticle
                    key={burst.id}
                    burst={burst}
                    onDone={() => onDone(burst.id)}
                />
            ))}
        </div>,
        document.body,
    );
}
