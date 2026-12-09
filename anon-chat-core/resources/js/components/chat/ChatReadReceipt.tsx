import { Check, CheckCheck } from 'lucide-react';
import { cn } from '@/lib/utils';

interface ChatReadReceiptProps {
    readState?: 'sent' | 'read';
    className?: string;
}

export function ChatReadReceipt({ readState, className }: ChatReadReceiptProps) {
    if (!readState) {
        return null;
    }

    const read = readState === 'read';

    return (
        <span
            className={cn(
                'inline-flex shrink-0 items-center',
                read ? 'text-sky-200' : 'text-white/55',
                className,
            )}
            aria-hidden
        >
            {read ? <CheckCheck className="h-3.5 w-3.5" /> : <Check className="h-3.5 w-3.5" />}
        </span>
    );
}
