import { useEffect } from 'react';
import { createPortal } from 'react-dom';
import { Check, Loader2, MessageCircle, Users } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import type { TruthOrDareMode } from '@/types/api';

interface ModeOption {
    id: TruthOrDareMode;
    label: string;
    description: string;
}

interface ChatGameStartSheetProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    modes: ModeOption[];
    selectedMode: TruthOrDareMode | null;
    onSelectMode: (mode: TruthOrDareMode) => void;
    onStart: () => void;
    starting?: boolean;
    error?: string | null;
}

function ModeIcon({ mode }: { mode: TruthOrDareMode }) {
    if (mode === 'with_moderator') {
        return <Users className="h-7 w-7" />;
    }

    return <MessageCircle className="h-7 w-7" />;
}

export function ChatGameStartSheet({
    open,
    onOpenChange,
    modes,
    selectedMode,
    onSelectMode,
    onStart,
    starting = false,
    error,
}: ChatGameStartSheetProps) {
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
                className="absolute inset-0 bg-black/50 backdrop-blur-[2px] animate-in fade-in duration-200"
                aria-label={t('common.cancel')}
                onClick={() => onOpenChange(false)}
            />

            <div className="absolute inset-x-0 bottom-0 mx-auto w-full max-w-[430px] sm:inset-x-auto sm:bottom-auto sm:left-1/2 sm:top-1/2 sm:-translate-x-1/2 sm:-translate-y-1/2 sm:max-w-md">
                <div
                    role="dialog"
                    aria-modal="true"
                    className={cn(
                        'relative bg-card shadow-2xl animate-in fade-in slide-in-from-bottom-4 duration-300',
                        'rounded-t-[20px] p-6 pb-[max(1.5rem,env(safe-area-inset-bottom))]',
                        'sm:rounded-2xl sm:pb-6',
                    )}
                >
                    <div className="mb-4 flex items-center gap-3">
                        <img
                            src="/images/games/truth-or-dare.svg"
                            alt=""
                            className="h-12 w-12 rounded-xl bg-brand/10 p-2"
                        />
                        <div>
                            <h2 className="text-lg font-semibold">{t('games.startInChatTitle')}</h2>
                            <p className="text-sm text-muted-foreground">{t('games.startInChatDesc')}</p>
                        </div>
                    </div>

                    <div className="grid gap-3 sm:grid-cols-2">
                        {modes.map((mode) => {
                            const selected = selectedMode === mode.id;

                            return (
                                <button
                                    key={mode.id}
                                    type="button"
                                    onClick={() => onSelectMode(mode.id)}
                                    className={cn(
                                        'group relative flex flex-col items-start gap-3 rounded-2xl border-2 p-4 text-start transition-all duration-300',
                                        'hover:scale-[1.02] active:scale-[0.98]',
                                        selected
                                            ? 'border-brand bg-brand/10 shadow-lg shadow-brand/15'
                                            : 'border-border bg-muted/30 hover:border-brand/40 hover:bg-muted/50',
                                    )}
                                >
                                    {selected ? (
                                        <span className="absolute end-3 top-3 flex h-6 w-6 items-center justify-center rounded-full bg-brand text-white">
                                            <Check className="h-3.5 w-3.5" />
                                        </span>
                                    ) : null}
                                    <div
                                        className={cn(
                                            'flex h-12 w-12 items-center justify-center rounded-xl transition-colors',
                                            selected
                                                ? 'bg-brand text-white'
                                                : 'bg-muted text-brand group-hover:bg-brand/15',
                                        )}
                                    >
                                        <ModeIcon mode={mode.id} />
                                    </div>
                                    <div className="space-y-1">
                                        <p className="font-semibold text-foreground">{mode.label}</p>
                                        <p className="text-xs leading-relaxed text-muted-foreground">
                                            {mode.description}
                                        </p>
                                    </div>
                                </button>
                            );
                        })}
                    </div>

                    {error ? (
                        <p className="mt-4 rounded-xl border border-red-500/30 bg-red-500/10 px-3 py-2 text-sm text-red-700 dark:text-red-300">
                            {error}
                        </p>
                    ) : null}

                    <div className="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                        <Button variant="outline" onClick={() => onOpenChange(false)} disabled={starting}>
                            {t('common.cancel')}
                        </Button>
                        <Button disabled={!selectedMode || starting} onClick={onStart}>
                            {starting ? <Loader2 className="h-4 w-4 animate-spin" /> : t('games.startGame')}
                        </Button>
                    </div>
                </div>
            </div>
        </div>,
        document.body,
    );
}
