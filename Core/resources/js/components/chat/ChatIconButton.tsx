import { type ReactNode } from 'react';
import { cn } from '@/lib/utils';

interface ChatIconButtonProps {
    children: ReactNode;
    onClick: () => void;
    'aria-label': string;
    className?: string;
}

export function ChatIconButton({ children, onClick, 'aria-label': ariaLabel, className }: ChatIconButtonProps) {
    return (
        <button
            type="button"
            onClick={onClick}
            aria-label={ariaLabel}
            className={cn(
                'flex h-10 w-10 shrink-0 items-center justify-center rounded-full text-foreground/80 transition-all duration-200 hover:bg-foreground/8 hover:text-foreground active:scale-95',
                className,
            )}
        >
            {children}
        </button>
    );
}
