import { Gamepad2, X } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { cn } from '@/lib/utils';
import { hasGameplayActions } from '@/lib/game-ui';
import type { ChatGameSession } from '@/types/api';

interface ChatGamePinnedBarProps {
    game: ChatGameSession;
    memberId?: number;
    onEndGame?: () => void;
    className?: string;
}

export function ChatGamePinnedBar({ game, memberId, onEndGame, className }: ChatGamePinnedBarProps) {
    const { t } = useTranslation();

    const summaryKey = game.pinned_summary
        ? (`games.pinned.${game.pinned_summary}` as const)
        : 'games.pinned.waiting';

    const isMyTurn =
        (game.active_user_id != null && game.active_user_id === memberId) ||
        (game.asker_id != null && game.asker_id === memberId);

    const showEndOnly = !hasGameplayActions(game.allowed_actions);

    return (
        <div
            className={cn(
                'pointer-events-auto flex items-center gap-2 border-b border-brand/25 bg-gradient-to-r from-brand/15 via-brand/10 to-transparent px-4 py-2.5 text-sm backdrop-blur-md animate-in fade-in slide-in-from-top-1 duration-300',
                isMyTurn && 'ring-1 ring-brand/20',
                className,
            )}
        >
            <div
                className={cn(
                    'flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-brand/15 transition-transform',
                    isMyTurn && 'animate-pulse scale-105',
                )}
            >
                <Gamepad2 className="h-4 w-4 text-brand" />
            </div>
            <div className="min-w-0 flex-1">
                <p className="font-medium text-foreground">{t('games.truthOrDare.title')}</p>
                <p className="truncate text-xs text-muted-foreground">
                    {t(summaryKey)}
                    {isMyTurn ? (
                        <span className="font-semibold text-brand"> · {t('games.yourTurn')}</span>
                    ) : null}
                </p>
            </div>
            {showEndOnly && onEndGame ? (
                <button
                    type="button"
                    onClick={onEndGame}
                    className="flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-red-600 transition-colors hover:bg-red-500/10 dark:text-red-400"
                    aria-label={t('games.actions.end')}
                >
                    <X className="h-4 w-4" />
                </button>
            ) : null}
        </div>
    );
}
