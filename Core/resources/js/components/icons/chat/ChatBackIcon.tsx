import { cn } from '@/lib/utils';

interface ChatBackIconProps {
    className?: string;
}

export function ChatBackIcon({ className }: ChatBackIconProps) {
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
            <path d="M14 6L8 12L14 18" />
        </svg>
    );
}
