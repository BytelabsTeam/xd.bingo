import { AlertCircle, Check, CheckCheck, Loader2 } from 'lucide-react';
import { cn } from '@/lib/utils';
import type { ChatSendStatus as ChatSendStatusType } from '@/types/api';

interface ChatSendStatusProps {
    sendStatus?: ChatSendStatusType;
    readState?: 'sent' | 'read';
    className?: string;
}

export function ChatSendStatus({ sendStatus, readState, className }: ChatSendStatusProps) {
    if (sendStatus === 'pending') {
        return (
            <Loader2
                className={cn('h-3.5 w-3.5 animate-spin text-white/55', className)}
                aria-hidden
            />
        );
    }

    if (sendStatus === 'failed') {
        return (
            <AlertCircle className={cn('h-3.5 w-3.5 text-red-300', className)} aria-hidden />
        );
    }

    if (readState != null) {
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
                {read ? (
                    <CheckCheck className="h-3.5 w-3.5" />
                ) : (
                    <Check className="h-3.5 w-3.5" />
                )}
            </span>
        );
    }

    if (sendStatus === 'sent') {
        return (
            <Check className={cn('h-3.5 w-3.5 text-white/55', className)} aria-hidden />
        );
    }

    return null;
}
