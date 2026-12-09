import { cn } from '@/lib/utils';
import type { ChatMessageReactionGroup } from '@/types/api';

interface ChatMessageReactionsProps {
    reactions: ChatMessageReactionGroup[];
    isOwn: boolean;
    onToggleOwn?: (emoji: string) => void;
}

export function ChatMessageReactions({ reactions, isOwn, onToggleOwn }: ChatMessageReactionsProps) {
    if (!reactions?.length) {
        return null;
    }

    return (
        <div
            data-message-reactions
            className={cn(
                'mt-0.5 flex w-fit max-w-[min(82%,320px)] flex-wrap gap-1 px-1',
                isOwn ? 'justify-end' : 'justify-start',
            )}
        >
            {reactions.map((group) => {
                const mine = group.reacted ?? group.includes_me ?? false;

                return (
                    <button
                        key={group.emoji}
                        type="button"
                        data-reaction-pill={mine ? true : undefined}
                        disabled={!mine || !onToggleOwn}
                        onClick={() => mine && onToggleOwn?.(group.emoji)}
                        className={cn(
                            'inline-flex items-center gap-0.5 rounded-full border px-2 py-0.5 text-xs shadow-sm transition-colors',
                            mine
                                ? 'border-brand/40 bg-brand/10 text-brand chat-reaction-pill-pop'
                                : 'border-border bg-card/90 text-foreground',
                            mine && onToggleOwn && 'active:scale-95',
                        )}
                    >
                        <span className="text-sm leading-none">{group.emoji}</span>
                        {group.count > 1 && (
                            <span className="tabular-nums text-[10px] font-medium text-muted-foreground">
                                {group.count}
                            </span>
                        )}
                    </button>
                );
            })}
        </div>
    );
}
