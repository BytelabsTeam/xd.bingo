import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

interface ChatBubbleMediaShellProps {
    isOwn: boolean;
    isFirstInGroup: boolean;
    isLastInGroup: boolean;
    caption?: string | null;
    meta: ReactNode;
    variant?: 'media' | 'voice' | 'document';
    children: ReactNode;
}

export function ChatBubbleMediaShell({
    isOwn,
    isFirstInGroup,
    isLastInGroup,
    caption,
    meta,
    variant = 'media',
    children,
}: ChatBubbleMediaShellProps) {
    const isVoice = variant === 'voice';
    const isDocument = variant === 'document';

    return (
        <div
            className={cn(
                'chat-bubble-media-shell w-full overflow-hidden shadow-sm',
                isVoice && 'chat-bubble-voice',
                isDocument && 'chat-bubble-document',
                !isVoice && !isDocument && 'chat-bubble-media',
                isOwn ? 'chat-message-hold-own' : 'chat-message-hold-partner',
                isOwn
                    ? cn(
                          'bg-brand text-white',
                          isFirstInGroup ? 'rounded-t-2xl' : 'rounded-t-lg',
                          isLastInGroup ? 'rounded-be-md rounded-bs-2xl' : 'rounded-b-lg',
                      )
                    : cn(
                          'bg-card text-foreground ring-1 ring-border',
                          isFirstInGroup ? 'rounded-t-2xl' : 'rounded-t-lg',
                          isLastInGroup ? 'rounded-bs-md rounded-be-2xl' : 'rounded-b-lg',
                      ),
            )}
        >
            <div className={cn('relative', isVoice || isDocument ? 'px-2 py-1.5' : 'p-0')}>
                {children}
                {!isVoice && !isDocument && (
                    <div className="pointer-events-none absolute inset-x-0 bottom-0 h-12 bg-gradient-to-t from-black/45 to-transparent" />
                )}
                <div
                    className={cn(
                        'pointer-events-none absolute bottom-1.5 end-2 z-10 inline-flex select-none items-center gap-0.5 text-[11px] leading-none tabular-nums',
                        isOwn || (!isVoice && !isDocument)
                            ? 'text-white/80 drop-shadow-sm'
                            : 'text-muted-foreground',
                        isVoice && isOwn && 'text-white/70',
                    )}
                >
                    {meta}
                </div>
            </div>
            {caption ? (
                <div
                    className={cn(
                        'border-t px-3 py-2 text-[15px] leading-[1.35] whitespace-pre-wrap break-words',
                        isOwn
                            ? 'border-white/15 text-white'
                            : 'border-border/60 text-foreground',
                    )}
                >
                    {caption}
                </div>
            ) : null}
        </div>
    );
}
