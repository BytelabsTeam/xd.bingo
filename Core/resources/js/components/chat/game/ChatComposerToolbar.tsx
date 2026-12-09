import { Gamepad2, HelpCircle, Loader2, Sparkles } from 'lucide-react';
import { cn } from '@/lib/utils';

interface ChatComposerToolbarProps {
    locale?: string;
    onChatAiSuggest?: () => void;
    chatAiSuggesting?: boolean;
    chatAiSuggestLabel?: string;
    showGameAi?: boolean;
    onGameAiAsk?: () => void;
    gameAiAskEnabled?: boolean;
    gameAiAsking?: boolean;
    gameAiAskLabel?: string;
    onOpenGames?: () => void;
    gamesLabel?: string;
    className?: string;
}

const iconButtonClass =
    'chat-glass-surface relative flex h-9 w-9 shrink-0 items-center justify-center rounded-full ring-1 ring-white/25 transition-all duration-300 hover:scale-105 active:scale-95 dark:ring-white/10';

export function ChatComposerToolbar({
    onChatAiSuggest,
    chatAiSuggesting = false,
    chatAiSuggestLabel = 'AI suggest reply',
    showGameAi = false,
    onGameAiAsk,
    gameAiAskEnabled = false,
    gameAiAsking = false,
    gameAiAskLabel = 'AI question',
    onOpenGames,
    gamesLabel = 'Games',
    className,
}: ChatComposerToolbarProps) {
    const showChatAi = Boolean(onChatAiSuggest);
    const showGames = Boolean(onOpenGames);
    const gameAiDisabled = !gameAiAskEnabled || gameAiAsking || chatAiSuggesting || !onGameAiAsk;

    if (!showChatAi && !showGameAi && !showGames) {
        return null;
    }

    return (
        <div
            className={cn(
                'flex items-center justify-between px-3 pb-1.5 animate-in fade-in slide-in-from-bottom-1 duration-300',
                className,
            )}
            dir="ltr"
        >
            <div className="flex min-h-9 items-center gap-2">
                {showChatAi ? (
                    <button
                        type="button"
                        onClick={onChatAiSuggest}
                        disabled={chatAiSuggesting || gameAiAsking}
                        aria-label={chatAiSuggestLabel}
                        title={chatAiSuggestLabel}
                        className={cn(iconButtonClass, 'text-brand hover:bg-brand/10 disabled:opacity-50')}
                    >
                        {chatAiSuggesting ? (
                            <Loader2 className="h-4 w-4 animate-spin" />
                        ) : (
                            <Sparkles className="h-4 w-4" />
                        )}
                    </button>
                ) : null}
                {showGameAi ? (
                    <button
                        type="button"
                        onClick={onGameAiAsk}
                        disabled={gameAiDisabled}
                        aria-label={gameAiAskLabel}
                        title={gameAiAskLabel}
                        className={cn(
                            iconButtonClass,
                            'text-violet-600 hover:bg-violet-500/10 disabled:opacity-40 dark:text-violet-400',
                        )}
                    >
                        {gameAiAsking ? (
                            <Loader2 className="h-4 w-4 animate-spin" />
                        ) : (
                            <HelpCircle className="h-4 w-4" />
                        )}
                    </button>
                ) : null}
            </div>

            <div className="flex min-h-9 items-center">
                {showGames ? (
                    <button
                        type="button"
                        onClick={onOpenGames}
                        aria-label={gamesLabel}
                        className={cn(
                            iconButtonClass,
                            'text-amber-600 hover:bg-amber-500/10 dark:text-amber-400',
                        )}
                    >
                        <Gamepad2 className="h-4 w-4" />
                    </button>
                ) : null}
            </div>
        </div>
    );
}
