import { useEffect } from 'react';
import { createPortal } from 'react-dom';
import { Loader2 } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import type { TruthOrDareMode } from '@/types/api';

interface GameStartSheetProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    title: string;
    description?: string;
    modes: { id: TruthOrDareMode; label: string }[];
    selectedMode: TruthOrDareMode | null;
    onSelectMode: (mode: TruthOrDareMode) => void;
    onPlayInChat: () => void;
    onPlayWithMatch: () => void;
    confirming?: boolean;
    error?: string | null;
}

export function GameStartSheet({
    open,
    onOpenChange,
    title,
    description,
    modes,
    selectedMode,
    onSelectMode,
    onPlayInChat,
    onPlayWithMatch,
    confirming = false,
    error,
}: GameStartSheetProps) {
    const { t } = useTranslation();

    useEffect(() => {
        if (!open) return;
        const prev = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        return () => {
            document.body.style.overflow = prev;
        };
    }, [open]);

    if (!open) return null;

    return createPortal(
        <div className="fixed inset-0 z-[200]">
            <button
                type="button"
                className="absolute inset-0 bg-black/45"
                aria-label={t('common.cancel')}
                onClick={() => onOpenChange(false)}
            />

            <div className="absolute inset-x-0 bottom-0 mx-auto w-full max-w-[430px] sm:inset-x-auto sm:bottom-auto sm:left-1/2 sm:top-1/2 sm:-translate-x-1/2 sm:-translate-y-1/2 sm:max-w-sm">
                <div
                    role="dialog"
                    aria-modal="true"
                    className={cn(
                        'relative bg-card shadow-2xl',
                        'rounded-t-[20px] p-6 pb-[max(1.5rem,env(safe-area-inset-bottom))]',
                        'sm:rounded-2xl sm:pb-6',
                    )}
                >
                    <h2 className="text-lg font-semibold">{title}</h2>
                    {description ? (
                        <p className="mt-2 text-sm text-muted-foreground">{description}</p>
                    ) : null}

                    <div className="mt-4 flex flex-wrap gap-2">
                        {modes.map((mode) => (
                            <button
                                key={mode.id}
                                type="button"
                                onClick={() => onSelectMode(mode.id)}
                                className={cn(
                                    'rounded-full px-4 py-2 text-sm font-medium transition-colors',
                                    selectedMode === mode.id
                                        ? 'bg-brand text-white shadow-sm'
                                        : 'bg-muted text-foreground ring-1 ring-border hover:bg-muted/80',
                                )}
                            >
                                {mode.label}
                            </button>
                        ))}
                    </div>

                    {error ? (
                        <p className="mt-4 rounded-xl border border-red-500/30 bg-red-500/10 px-3 py-2 text-sm text-red-700 dark:text-red-300">
                            {error}
                        </p>
                    ) : null}

                    <div className="mt-6 flex flex-col gap-3">
                        <Button
                            size="lg"
                            disabled={!selectedMode || confirming}
                            onClick={onPlayInChat}
                        >
                            {confirming ? (
                                <Loader2 className="h-4 w-4 animate-spin" />
                            ) : (
                                t('games.playInChat')
                            )}
                        </Button>
                        <Button
                            variant="outline"
                            size="lg"
                            disabled={!selectedMode || confirming}
                            onClick={onPlayWithMatch}
                        >
                            {t('games.playWithMatch')}
                        </Button>
                        <Button variant="ghost" onClick={() => onOpenChange(false)}>
                            {t('common.cancel')}
                        </Button>
                    </div>
                </div>
            </div>
        </div>,
        document.body,
    );
}
