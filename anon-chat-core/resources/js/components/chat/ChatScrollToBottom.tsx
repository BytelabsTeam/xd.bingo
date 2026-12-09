import { ChevronDown } from 'lucide-react';
import { cn } from '@/lib/utils';

interface ChatScrollToBottomProps {
    visible: boolean;
    unreadCount: number;
    ariaLabel: string;
    onClick: () => void;
    className?: string;
}

export function ChatScrollToBottom({
    visible,
    unreadCount,
    ariaLabel,
    onClick,
    className,
}: ChatScrollToBottomProps) {
    const badgeLabel = unreadCount > 99 ? '99+' : String(unreadCount);

    return (
        <button
            type="button"
            aria-label={ariaLabel}
            onClick={onClick}
            className={cn(
                'absolute right-3 z-30 flex h-11 w-11 items-center justify-center rounded-full bg-card/75 text-foreground shadow-lg ring-1 ring-border/50 backdrop-blur-xl transition-all duration-300 ease-out',
                visible
                    ? 'pointer-events-auto translate-y-0 opacity-100'
                    : 'pointer-events-none translate-y-3 opacity-0',
                className,
            )}
        >
            <ChevronDown className={cn('h-5 w-5', visible && 'chat-scroll-chevron-bounce')} />
            {unreadCount > 0 && (
                <span className="absolute -right-1 -top-1 flex h-5 min-w-5 items-center justify-center rounded-full bg-brand px-1 text-[11px] font-semibold leading-none text-white">
                    {badgeLabel}
                </span>
            )}
        </button>
    );
}
