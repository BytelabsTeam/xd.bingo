import { useState } from 'react';
import { Loader2, Shuffle } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { useQuery } from '@tanstack/react-query';
import { gamesApi } from '@/api/games';
import { Button } from '@/components/ui/button';
import { ConfirmSheet } from '@/components/ui/confirm-sheet';
import { cn } from '@/lib/utils';
import { hasGameplayActions } from '@/lib/game-ui';
import { useLocale } from '@/hooks/useLocale';
import type { ChatGameSession, TruthOrDareCategoryCode, TruthOrDareGameAction } from '@/types/api';

interface ChatGameActionBarProps {
    game: ChatGameSession;
    sessionId: number;
    onAction: (action: TruthOrDareGameAction, categoryCode?: string) => Promise<void>;
    className?: string;
}

export function ChatGameActionBar({ game, sessionId, onAction, className }: ChatGameActionBarProps) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const [busy, setBusy] = useState<TruthOrDareGameAction | null>(null);
    const [endOpen, setEndOpen] = useState(false);

    const showCategories = game.allowed_actions.includes('choose_category');
    const canShowBar = hasGameplayActions(game.allowed_actions);

    const { data: categories = [] } = useQuery({
        queryKey: ['truth-or-dare-categories', sessionId],
        queryFn: gamesApi.categories,
        enabled: showCategories && canShowBar,
        staleTime: 60_000,
    });

    const runAction = async (action: TruthOrDareGameAction, categoryCode?: string) => {
        setBusy(action);
        try {
            await onAction(action, categoryCode);
        } finally {
            setBusy(null);
        }
    };

    const categoryName = (code: string) => {
        const row = categories.find((c) => c.code === code);
        if (!row) return code;
        return locale === 'fa' ? row.name_fa : row.name_en;
    };

    if (!canShowBar) {
        return null;
    }

    return (
        <>
            <div
                className={cn(
                    'pointer-events-auto border-t border-brand/20 bg-card/95 px-3 py-2.5 backdrop-blur-md animate-in fade-in slide-in-from-bottom-2 duration-300',
                    className,
                )}
            >
                {showCategories ? (
                    <div className="flex flex-wrap gap-2">
                        {categories.map((category, index) => (
                            <Button
                                key={category.id}
                                size="sm"
                                variant="outline"
                                disabled={busy != null}
                                className="animate-in fade-in zoom-in-95 border-brand/25 transition-transform hover:scale-[1.02] active:scale-95"
                                style={{ animationDelay: `${index * 40}ms` }}
                                onClick={() =>
                                    void runAction(
                                        'choose_category',
                                        category.code as TruthOrDareCategoryCode,
                                    )
                                }
                            >
                                {busy === 'choose_category' ? (
                                    <Loader2 className="h-4 w-4 animate-spin" />
                                ) : (
                                    categoryName(category.code)
                                )}
                            </Button>
                        ))}
                    </div>
                ) : (
                    <div className="flex flex-wrap gap-2">
                        {game.allowed_actions.includes('reshuffle') && (
                            <Button
                                size="sm"
                                variant="outline"
                                disabled={busy != null}
                                className="transition-transform hover:scale-[1.02] active:scale-95"
                                onClick={() => void runAction('reshuffle')}
                            >
                                {busy === 'reshuffle' ? (
                                    <Loader2 className="h-4 w-4 animate-spin" />
                                ) : (
                                    <>
                                        <Shuffle className="me-1.5 h-4 w-4" />
                                        {t('games.actions.reshuffle')}
                                    </>
                                )}
                            </Button>
                        )}
                        {game.allowed_actions.includes('answered') && (
                            <Button
                                size="sm"
                                disabled={busy != null}
                                className="bg-brand shadow-md shadow-brand/20 transition-transform hover:scale-[1.02] active:scale-95"
                                onClick={() => void runAction('answered')}
                            >
                                {busy === 'answered' ? (
                                    <Loader2 className="h-4 w-4 animate-spin" />
                                ) : (
                                    t('games.actions.answered')
                                )}
                            </Button>
                        )}
                        {game.allowed_actions.includes('continue') && (
                            <Button
                                size="sm"
                                disabled={busy != null}
                                className="transition-transform hover:scale-[1.02] active:scale-95"
                                onClick={() => void runAction('continue')}
                            >
                                {busy === 'continue' ? (
                                    <Loader2 className="h-4 w-4 animate-spin" />
                                ) : (
                                    t('games.actions.continue')
                                )}
                            </Button>
                        )}
                        {game.allowed_actions.includes('end_game') && (
                            <Button
                                size="sm"
                                variant="ghost"
                                className="text-red-600 dark:text-red-400"
                                disabled={busy != null}
                                onClick={() => setEndOpen(true)}
                            >
                                {t('games.actions.end')}
                            </Button>
                        )}
                    </div>
                )}
            </div>

            <ConfirmSheet
                open={endOpen}
                onOpenChange={setEndOpen}
                title={t('games.endConfirmTitle')}
                description={t('games.endConfirmDesc')}
                cancelLabel={t('common.cancel')}
                confirmLabel={t('games.actions.end')}
                destructive
                confirming={busy === 'end_game'}
                onConfirm={() => void runAction('end_game').then(() => setEndOpen(false))}
            />
        </>
    );
}
