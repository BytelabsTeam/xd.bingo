import { CornerUpLeft } from 'lucide-react';
import { cn } from '@/lib/utils';

interface ChatSwipeReplyHintProps {
    /** 0–1 swipe progress toward reply commit */
    progress: number;
    /** True while finger is still dragging */
    dragging: boolean;
}

/**
 * Shown while swiping a message left; hint sits on the physical right (opposite the swipe).
 */
export function ChatSwipeReplyHint({ progress, dragging }: ChatSwipeReplyHintProps) {
    const ready = progress >= 1;
    const visible = progress > 0.06;

    const scale = 0.42 + progress * 0.58;
    const opacity = Math.min(1, progress * 1.25);
    /** Icon emerges from the edge opposite the swipe (physical right in LTR). */
    const emergeX = (1 - progress) * 14;
    const iconRotate = -14 + progress * 14;
    const ringSpread = progress * 10;

    if (!visible) {
        return null;
    }

    return (
        <div
            className={cn(
                'pointer-events-none absolute inset-y-0 z-0 flex w-14 items-center justify-center',
                'end-0 rtl:end-auto rtl:start-0',
            )}
            aria-hidden
        >
            <div
                className={cn(
                    'relative flex h-10 w-10 items-center justify-center rounded-full',
                    ready
                        ? 'bg-brand text-brand-foreground chat-reply-hint--ready'
                        : 'bg-brand/12 text-brand',
                    !dragging && 'chat-reply-hint--release',
                )}
                style={{
                    opacity,
                    transform: `scale(${ready ? 1.08 : scale}) translateX(${emergeX}px)`,
                    boxShadow: ready
                        ? undefined
                        : `0 0 0 ${ringSpread}px color-mix(in oklch, var(--color-brand) ${Math.round(progress * 28)}%, transparent)`,
                }}
            >
                <span
                    className="inline-flex rtl:-scale-x-100"
                    style={{
                        transform: `rotate(${iconRotate}deg) scale(${0.88 + progress * 0.12})`,
                        transition: dragging ? 'none' : 'transform 220ms cubic-bezier(0.34, 1.2, 0.64, 1)',
                    }}
                >
                    <CornerUpLeft className="h-5 w-5" strokeWidth={ready ? 2.5 : 2.25} />
                </span>
            </div>
        </div>
    );
}
