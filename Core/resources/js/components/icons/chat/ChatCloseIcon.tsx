import { cn } from '@/lib/utils';

interface ChatCloseIconProps {
    className?: string;
}

export function ChatCloseIcon({ className }: ChatCloseIconProps) {
    return (
        <svg
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            strokeWidth="2"
            strokeLinecap="round"
            strokeLinejoin="round"
            className={cn('h-[22px] w-[22px] rotate-180', className)}
            aria-hidden
        >
            <path d="M7 10L12 15L17 10" />
        </svg>
    );
}
